<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminAccessController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function sendOtp(Request $request)
    {
        $data = $request->validate(['email' => 'required|string|email|max:255']);

        $delivery = DB::transaction(function () use ($data) {
            $user = User::where('email', $data['email'])->lockForUpdate()->first();
            if (!$user || !$user->canSignIn() || $user->access_role !== null) {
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
            if (!$user || !$user->canSignIn() || $user->access_role !== null) {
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

        foreach (User::where('access_role', User::ROLE_SUPERADMIN)->where('is_active', true)->whereNull('deleted_at')->pluck('email') as $email) {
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

        $data = $request->validate([
            'status' => 'sometimes|required|string|in:current,deleted',
            'account_group' => 'sometimes|required|string|in:all,individual,corporate,admin,superadmin',
            'search' => 'nullable|string|max:120',
            'created_from' => 'nullable|date_format:Y-m-d\TH:i:sP',
            'created_to' => 'nullable|date_format:Y-m-d\TH:i:sP',
        ]);
        $query = User::query();

        if (($data['status'] ?? 'current') === 'deleted') {
            $query->whereNotNull('deleted_at')->orderByDesc('deleted_at');
        } else {
            $query->whereNull('deleted_at');
        }

        switch ($data['account_group'] ?? 'all') {
            case 'individual':
                $query->whereNull('access_role')
                    ->whereIn(DB::raw('LOWER(TRIM(user_type))'), ['i', 'individual']);
                break;
            case 'corporate':
                $query->whereNull('access_role')
                    ->whereIn(DB::raw('LOWER(TRIM(user_type))'), ['c', 'company', 'corporate', 'company/corporate']);
                break;
            case 'admin':
                $query->where('access_role', User::ROLE_ADMIN);
                break;
            case 'superadmin':
                $query->where('access_role', User::ROLE_SUPERADMIN);
                break;
        }

        $words = preg_split('/\s+/u', trim($data['search'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($words as $word) {
            $pattern = '%' . strtr(mb_strtolower($word), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $query->where(function ($matches) use ($pattern) {
                $matches->whereRaw("LOWER(first_name) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(middle_name) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(last_name) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        $timezone = config('app.timezone');
        $from = isset($data['created_from']) ? Carbon::parse($data['created_from'])->tz($timezone) : null;
        $to = isset($data['created_to']) ? Carbon::parse($data['created_to'])->tz($timezone) : null;

        if ($from && $to && $from->gt($to)) {
            throw ValidationException::withMessages(['created_to' => 'Created to must be at or after Created from.']);
        }
        if ($from) {
            $query->where('created_at', '>=', $from->toDateTimeString());
        }
        if ($to) {
            $query->where('created_at', '<=', $to->toDateTimeString());
        }

        $users = $query->orderByDesc('id')->paginate(25, [
            'id', 'first_name', 'middle_name', 'last_name', 'email', 'user_type', 'access_role', 'created_at',
            'is_active', 'deleted_at',
        ])->withQueryString();
        $users->through(fn (User $user) => $this->directoryUser($user));

        return response()->json($users)->header('Cache-Control', 'no-store');
    }

    public function updateUser(Request $request, int $userId)
    {
        $this->requireSuperadmin($request);
        $data = $request->validate([
            'first_name' => 'required|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($userId)],
        ]);

        return DB::transaction(function () use ($userId, $data) {
            $user = $this->manageableUser($userId);
            $user->fill($data);

            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
                $this->revokeAccountAccess($user);
            }

            $user->save();

            return response()->json(['data' => $this->directoryUser($user)]);
        }, 3);
    }

    public function updateUserStatus(Request $request, int $userId)
    {
        $this->requireSuperadmin($request);
        $data = $request->validate(['is_active' => 'required|boolean']);

        return DB::transaction(function () use ($userId, $data) {
            $user = $this->manageableUser($userId);
            $user->is_active = (bool) $data['is_active'];
            $user->save();

            if (!$user->is_active) {
                $this->revokeAccountAccess($user);
            }

            return response()->json(['data' => $this->directoryUser($user)]);
        }, 3);
    }

    public function deleteUser(Request $request, int $userId)
    {
        $this->requireSuperadmin($request);

        return DB::transaction(function () use ($userId) {
            $user = $this->manageableUser($userId, true);
            $user->is_active = false;
            $user->deleted_at ??= now();
            $user->save();
            $this->revokeAccountAccess($user);

            return response()->json(['data' => $this->directoryUser($user)]);
        }, 3);
    }

    public function revokeAdminRole(Request $request, int $userId)
    {
        $this->requireSuperadmin($request);

        return DB::transaction(function () use ($userId) {
            $user = $this->manageableUser($userId);

            if ($user->access_role === User::ROLE_ADMIN) {
                $user->forceFill(['access_role' => null])->save();
                $this->requests()->where('user_id', $userId)
                    ->update(['approved_at' => null, 'approved_by' => null]);
                $this->revokeAccountAccess($user);
            }

            return response()->json(['data' => $this->directoryUser($user)]);
        }, 3);
    }

    private function manageableUser(int $userId, bool $allowDeleted = false): User
    {
        $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
        abort_if($user->access_role === User::ROLE_SUPERADMIN, 403, 'Superadmin accounts are managed from the server.');
        abort_if(!$allowDeleted && $user->deleted_at !== null, 409, 'Deleted accounts cannot be changed.');

        return $user;
    }

    private function revokeAccountAccess(User $user): void
    {
        $user->tokens()->delete();
        DB::table('password_reset_challenges')->where('user_id', $user->id)->delete();
        $this->requests()->where('user_id', $user->id)->whereNull('approved_at')
            ->update(['otp_hash' => null, 'verified_at' => null, 'expires_at' => now()]);
    }

    private function directoryUser(User $user): array
    {
        return [
            'id' => $user->id,
            'first_name' => $user->first_name,
            'middle_name' => $user->middle_name,
            'last_name' => $user->last_name,
            'full_name' => $this->fullName($user),
            'email' => $user->email,
            'user_type' => $user->user_type,
            'access_role' => $user->access_role,
            'is_active' => $user->canSignIn(),
            'deleted_at' => $user->deleted_at?->toIso8601String(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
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
                $record?->verified_at && !$record->approved_at && $record->email === $user->email && $user->access_role === null && $user->canSignIn(),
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
