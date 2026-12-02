<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class PasswordResetController extends Controller
{
    private const EXPIRY_MINUTES = 10;
    private const MAX_ATTEMPTS = 5;

    public function activity(Request $request)
    {
        $latest = $this->challenge($request->user())->first();
        $data = null;

        if ($latest) {
            $expires = Carbon::parse($latest->expires_at);
            $status = match (true) {
                !$latest->otp_hash && !$latest->reset_token_hash => 'used',
                $expires->lte(now()) => 'expired',
                $latest->attempts >= self::MAX_ATTEMPTS => 'locked',
                $latest->reset_token_hash !== null => 'verified',
                default => 'pending',
            };

            $data = [
                'requested_at' => Carbon::parse($latest->requested_at)->toIso8601String(),
                'expires_at' => $expires->toIso8601String(),
                'status' => $status,
                'failed_attempts' => (int) $latest->attempts,
            ];
        }

        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }

    public function sendOtp(Request $request)
    {
        $data = $request->validate(['email' => 'required|string|email|max:255']);

        $delivery = DB::transaction(function () use ($data) {
            $user = $this->lockUser($data['email']);

            if (!$user) {
                return null;
            }

            $challenge = $this->challenge($user);
            $previous = $challenge->first();
            $now = now();

            if ($previous && $previous->requested_at > $now->copy()->subMinute()->toDateTimeString()) {
                return null;
            }

            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            $challenge->updateOrInsert(['user_id' => $user->id], [
                'otp_hash' => $this->digest($user, 'otp', $otp),
                'reset_token_hash' => null,
                'attempts' => 0,
                'requested_at' => $now,
                'expires_at' => $now->copy()->addMinutes(self::EXPIRY_MINUTES),
            ]);

            return [$user->email, $otp];
        }, 3);

        if ($delivery) {
            [$email, $otp] = $delivery;

            try {
                Mail::raw(
                    "Your ExpenseTracker password reset code is {$otp}. It expires in " . self::EXPIRY_MINUTES . " minutes.",
                    fn ($message) => $message->to($email)->subject('ExpenseTracker password reset code')
                );
            } catch (\Exception $exception) {
                Log::warning('Password reset email delivery failed.', ['exception_type' => get_class($exception)]);
            }
        }

        return response()->json(['message' => 'If the account exists, a reset code will be sent to its email address.'], 202);
    }

    public function verifyOtp(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|string|email|max:255',
            'otp' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
        ]);

        return DB::transaction(function () use ($data) {
            $user = $this->lockUser($data['email']);
            $challenge = $user ? $this->challenge($user) : null;
            $active = $challenge?->where('expires_at', '>', now())->first();

            if (!$active?->otp_hash || $active->attempts >= self::MAX_ATTEMPTS) {
                return $this->invalidCode();
            }

            if (!hash_equals($active->otp_hash, $this->digest($user, 'otp', $data['otp']))) {
                $challenge->increment('attempts');

                return $this->invalidCode();
            }

            $token = bin2hex(random_bytes(32));

            $challenge->update([
                'otp_hash' => null,
                'reset_token_hash' => $this->digest($user, 'reset', $token),
                'expires_at' => now()->addMinutes(self::EXPIRY_MINUTES),
            ]);

            return response()->json([
                'message' => 'Reset code verified.',
                'reset_token' => $token,
                'expires_in' => self::EXPIRY_MINUTES * 60,
            ])->header('Cache-Control', 'no-store');
        }, 3);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|string|email|max:255',
            'reset_token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'password' => 'required|string|min:6|max:72|confirmed',
        ]);

        return DB::transaction(function () use ($data) {
            $user = $this->lockUser($data['email']);
            $challenge = $user ? $this->challenge($user) : null;
            $active = $challenge?->where('expires_at', '>', now())->first();

            if (!$active?->reset_token_hash
                || !hash_equals($active->reset_token_hash, $this->digest($user, 'reset', $data['reset_token']))) {
                return response()->json(['message' => 'The reset token is invalid or expired.'], 422);
            }

            $user->forceFill(['password' => Hash::make($data['password'])])->save();
            $user->tokens()->delete();
            $challenge->update(['otp_hash' => null, 'reset_token_hash' => null]);

            return response()->json(['message' => 'Password changed successfully. Please sign in again.']);
        }, 3);
    }

    private function lockUser(string $email): ?User
    {
        $user = User::where('email', $email)->lockForUpdate()->first();

        return $user?->canSignIn() ? $user : null;
    }

    private function challenge(User $user)
    {
        return DB::table('password_reset_challenges')->where('user_id', $user->id);
    }

    private function digest(User $user, string $purpose, string $secret): string
    {
        return hash_hmac(
            'sha256',
            json_encode([$purpose, $user->id, $user->email, $user->password, $secret], JSON_THROW_ON_ERROR),
            config('app.key')
        );
    }

    private function invalidCode()
    {
        return response()->json(['message' => 'The reset code is invalid or expired.'], 422);
    }
}
