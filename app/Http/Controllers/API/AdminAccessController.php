<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AdminAccessController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function sendOtp(Request $request)
    {
        $data = $request->validate(['email' => 'required|string|email|max:255']);

        $delivery = DB::transaction(function () use ($data) {
            $user = User::where('email', $data['email'])->lockForUpdate()->first();
            if (!$user || $user->access_role !== null) {
                return null;
            }

            $existing = $this->requests()->where('user_id', $user->id)->first();
            $now = now();
            if ($existing && $existing->email === $user->email
                && ($existing->verified_at || Carbon::parse($existing->requested_at)->gt($now->copy()->subMinute()))) {
                return null;
            }

            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $this->requests()->updateOrInsert(['user_id' => $user->id], [
                'email' => $user->email,
                'otp_hash' => $this->digest($user, $otp),
                'attempts' => 0,
                'requested_at' => $now,
                'expires_at' => $now->copy()->addMinutes(10),
                'verified_at' => null,
                'approved_at' => null,
                'approved_by' => null,
            ]);

            return [$user->email, $otp];
        }, 3);

        if ($delivery) {
            [$email, $otp] = $delivery;
            $this->mail($email, 'ExpenseTracker admin access code', "Your admin access verification code is {$otp}. It expires in 10 minutes.");
        }

        return response()->json(['message' => 'If this account is eligible, a verification code will be sent to its registered email.'], 202);
    }

    public function verifyOtp(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|string|email|max:255',
            'otp' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
        ]);

        $verifiedEmail = DB::transaction(function () use ($data) {
            $user = User::where('email', $data['email'])->lockForUpdate()->first();
            if (!$user || $user->access_role !== null) {
                return null;
            }

            $query = $this->requests()->where('user_id', $user->id)->where('email', $user->email);
            $record = (clone $query)->where('expires_at', '>', now())->first();

            if (!$record?->otp_hash || $record->attempts >= self::MAX_ATTEMPTS) {
                return null;
            }

            if (!hash_equals($record->otp_hash, $this->digest($user, $data['otp']))) {
                $query->increment('attempts');

                return null;
            }

            $query->update(['otp_hash' => null, 'verified_at' => now()]);

            return $user->email;
        }, 3);

        if (!$verifiedEmail) {
            return response()->json(['message' => 'The verification code is invalid or expired.'], 422);
        }

        foreach (User::where('access_role', User::ROLE_SUPERADMIN)->pluck('email') as $email) {
            $this->mail($email, 'ExpenseTracker admin access request', "{$verifiedEmail} verified their email and requested admin access. Sign in to review it.");
        }

        return response()->json(['message' => 'Your admin access request was sent for approval.']);
    }

    public function index(Request $request)
    {
        $this->requireSuperadmin($request);
        $records = $this->requests()
            ->leftJoin('users', 'users.id', '=', 'admin_access_requests.user_id')
            ->orderByDesc('admin_access_requests.requested_at')
            ->orderByDesc('admin_access_requests.user_id')
            ->paginate(25, [
                'admin_access_requests.user_id', 'admin_access_requests.email',
                'admin_access_requests.requested_at', 'admin_access_requests.expires_at',
                'admin_access_requests.attempts', 'admin_access_requests.verified_at',
                'admin_access_requests.approved_at',
                'users.first_name', 'users.middle_name', 'users.last_name',
            ]);

        $records->through(function ($record) {
            $record->full_name = $this->fullName($record);
            unset($record->first_name, $record->middle_name, $record->last_name);
            $record->status = match (true) {
                $record->approved_at !== null => 'approved',
                $record->verified_at !== null => 'pending_approval',
                $record->attempts >= self::MAX_ATTEMPTS => 'locked',
                Carbon::parse($record->expires_at)->lte(now()) => 'expired',
                default => 'awaiting_verification',
            };

            foreach (['requested_at', 'expires_at', 'verified_at', 'approved_at'] as $field) {
                $record->$field = $record->$field ? Carbon::parse($record->$field)->toIso8601String() : null;
            }

            return $record;
        });

        return response()->json($records)->header('Cache-Control', 'no-store');
    }

    public function users(Request $request)
    {
        $this->requireSuperadmin($request);

        $users = User::orderByDesc('id')->paginate(25, [
            'id', 'first_name', 'middle_name', 'last_name', 'email', 'user_type', 'access_role', 'created_at',
        ]);
        $users->through(fn (User $user) => [
            'id' => $user->id,
            'full_name' => $this->fullName($user),
            'email' => $user->email,
            'user_type' => $user->user_type,
            'access_role' => $user->access_role,
            'created_at' => $user->created_at?->toIso8601String(),
        ]);

        return response()->json($users)->header('Cache-Control', 'no-store');
    }

    private function fullName(object $user): string
    {
        return implode(' ', array_filter([$user->first_name, $user->middle_name, $user->last_name]));
    }

    public function approve(Request $request, int $userId)
    {
        $this->requireSuperadmin($request);

        return DB::transaction(function () use ($request, $userId) {
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $query = $this->requests()->where('user_id', $userId);
            $record = $query->first();

            if ($record?->approved_at && $user->access_role === User::ROLE_ADMIN) {
                return response()->json(['message' => 'Admin access already approved.']);
            }

            abort_unless(
                $record?->verified_at && !$record->approved_at && $record->email === $user->email && $user->access_role === null,
                409,
                'This request is no longer eligible for approval.'
            );

            $user->forceFill(['access_role' => User::ROLE_ADMIN])->save();
            $user->tokens()->delete();
            $query->update(['approved_at' => now(), 'approved_by' => $request->user()->id]);

            return response()->json(['message' => 'Admin access approved.']);
        }, 3);
    }

    private function requireSuperadmin(Request $request): void
    {
        abort_unless($request->user()->access_role === User::ROLE_SUPERADMIN, 403);
    }

    private function requests()
    {
        return DB::table('admin_access_requests');
    }

    private function digest(User $user, string $otp): string
    {
        return hash_hmac('sha256', json_encode(['admin-access', $user->id, $user->email, $otp], JSON_THROW_ON_ERROR), config('app.key'));
    }

    private function mail(string $email, string $subject, string $body): void
    {
        try {
            Mail::raw($body, fn ($message) => $message->to($email)->subject($subject));
        } catch (\Exception $exception) {
            Log::warning('Admin access email delivery failed.', ['exception_type' => get_class($exception)]);
        }
    }
}
