<?php

namespace App\Http\Controllers\Superadmin\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Superadmin\Auth\LoginRequest;
use App\Http\Requests\Superadmin\Auth\UpdatePasswordRequest;
use App\Http\Requests\Superadmin\Auth\UpdateProfileRequest;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\User;
use App\Services\Superadmin\Settings\FileStorageSettingService;
use App\Services\Superadmin\Settings\SecuritySettingService;
use App\Services\Superadmin\Settings\TwoFactorAuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private SecuritySettingService $securitySettingService,
        private TwoFactorAuthenticationService $twoFactorAuthenticationService,
        private FileStorageSettingService $fileStorageSettingService
    ) {}

    // login function
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();

        /*
        |--------------------------------------------------------------------------
        | Security Settings
        |--------------------------------------------------------------------------
        */

        $securitySettings = $this->securitySettingService
            ->getSecuritySettings();

        /*
        |--------------------------------------------------------------------------
        | Remember Me
        |--------------------------------------------------------------------------
        */

        $rememberMe = (bool) (
            $credentials['remember_me'] ?? false
        );

        $rememberMeEnabled = (bool) (
            $securitySettings->remember_me
        );

        /*
        |--------------------------------------------------------------------------
        | Respect System Remember Me Setting
        |--------------------------------------------------------------------------
        */

        if (! $rememberMeEnabled) {
            $rememberMe = false;
        }

        /*
        |--------------------------------------------------------------------------
        | Login Attempt Protection
        |--------------------------------------------------------------------------
        */

        $loginAttemptProtection = (bool) (
            $securitySettings->login_attempt_protection
        );

        $maxFailedAttempts = (int) (
            $securitySettings->max_failed_attempts
        );

        $lockoutDuration = (int) (
            $securitySettings->lockout_duration
        );

        /*
        |--------------------------------------------------------------------------
        | Login Rate Limiter Key
        |--------------------------------------------------------------------------
        |
        | Email + IP address are used together.
        |
        */

        $loginKey = 'login:'.
            strtolower($credentials['email']).
            '|'.
            $request->ip();

        /*
        |--------------------------------------------------------------------------
        | Check Existing Login Lockout
        |--------------------------------------------------------------------------
        */

        if ($loginAttemptProtection) {

            if (
                RateLimiter::tooManyAttempts(
                    $loginKey,
                    $maxFailedAttempts
                )
            ) {

                $seconds = RateLimiter::availableIn(
                    $loginKey
                );

                $minutes = max(
                    1,
                    ceil($seconds / 60)
                );

                throw ValidationException::withMessages([
                    'email' => [
                        "Too many failed login attempts. Please try again in {$minutes} minute(s).",
                    ],
                ]);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Find Active User
        |--------------------------------------------------------------------------
        */

        $user = User::where(
            'email',
            $credentials['email']
        )
            ->whereIn('user_type', ['Super Admin', 'Admin', 'Sub Admin'])
            ->where(
                'status',
                'active'
            )
            ->first();

        /*
        |--------------------------------------------------------------------------
        | Validate Email + Password
        |--------------------------------------------------------------------------
        */

        if (
            ! $user ||
            ! Hash::check(
                $credentials['password'],
                $user->password
            )
        ) {

            /*
            |--------------------------------------------------------------------------
            | Record Failed Login Attempt
            |--------------------------------------------------------------------------
            */

            if ($loginAttemptProtection) {

                RateLimiter::hit(
                    $loginKey,
                    $lockoutDuration * 60
                );

                $attempts = RateLimiter::attempts(
                    $loginKey
                );

                /*
                |--------------------------------------------------------------------------
                | Maximum Failed Attempts Reached
                |--------------------------------------------------------------------------
                */

                if (
                    $attempts >= $maxFailedAttempts
                ) {

                    throw ValidationException::withMessages([
                        'email' => [
                            "Too many failed login attempts. Please try again in {$lockoutDuration} minute(s).",
                        ],
                    ]);
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Invalid Credentials
            |--------------------------------------------------------------------------
            */

            throw ValidationException::withMessages([
                'email' => [
                    'The provided credentials are incorrect.',
                ],
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Password Authentication Successful
        |--------------------------------------------------------------------------
        |
        | At this point:
        |
        | Email       = correct
        | Password    = correct
        |
        | But we have NOT created a Sanctum token yet.
        |
        */

        if ($loginAttemptProtection) {

            RateLimiter::clear(
                $loginKey
            );
        }

        /*
        |--------------------------------------------------------------------------
        | TWO-FACTOR AUTHENTICATION
        |--------------------------------------------------------------------------
        |
        | 2FA will only be required when BOTH conditions are true:
        |
        | 1. Administrator allows user 2FA
        | 2. This user has enabled 2FA
        |
        */

        $twoFactorAllowed = (bool) (
            $securitySettings->allow_user_two_factor
        );

        $userHasTwoFactor = (bool) (
            $user->two_factor_enabled
        );

        if (
            $twoFactorAllowed &&
            $userHasTwoFactor
        ) {

            /*
            |--------------------------------------------------------------------------
            | Generate Temporary 2FA Challenge
            |--------------------------------------------------------------------------
            |
            | IMPORTANT:
            |
            | This is NOT a Sanctum token.
            |
            | It is only a temporary token used to complete
            | the second authentication step.
            |
            */

            $twoFactorToken = Str::random(64);

            /*
            |--------------------------------------------------------------------------
            | Hash Temporary Token For Cache Key
            |--------------------------------------------------------------------------
            |
            | We never use the raw challenge token as the cache key.
            |
            */

            $challengeKey = 'login_2fa:'.
                hash(
                    'sha256',
                    $twoFactorToken
                );

            /*
            |--------------------------------------------------------------------------
            | Store Temporary 2FA Challenge
            |--------------------------------------------------------------------------
            |
            | Challenge expires after 5 minutes.
            |
            */

            Cache::put(
                $challengeKey,
                [
                    'user_id' => $user->id,

                    'remember_me' => $rememberMe,
                ],
                now()->addMinutes(5)
            );

            /*
            |--------------------------------------------------------------------------
            | IMPORTANT
            |--------------------------------------------------------------------------
            |
            | DO NOT:
            |
            | - create Sanctum token
            | - update last_login_at
            | - create login activity
            |
            | These happen only after successful 2FA.
            |
            */

            return response()->json([
                'message' => 'Two-factor authentication required.',

                'requires_two_factor' => true,

                'two_factor_token' => $twoFactorToken,
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | NORMAL LOGIN
        |--------------------------------------------------------------------------
        |
        | 2FA is not required.
        |
        | completeLogin() will:
        |
        | - update last_login_at
        | - create login activity
        | - create Sanctum token
        |
        */

        return $this->completeLogin(
            $user,
            $rememberMe,
            $request
        );
    }

    /**
     * Complete the login flow based on user role and company access.
     */
    // private function completeLogin(
    //     User $user,
    //     bool $rememberMe,
    //     Request $request
    // ): JsonResponse {
    //     $normalizedType = strtolower(str_replace(' ', '_', (string) $user->user_type));

    //     if ($normalizedType === 'super_admin') {
    //         return $this->issueLoginResponse($user, null, $rememberMe, $request);
    //     }

    //     if ($normalizedType === 'admin') {
    //         $companies = $this->getEligibleCompanies($user);

    //         if ($companies->isEmpty()) {
    //             return response()->json([
    //                 'message' => 'You do not have access to any active company.',
    //             ], 403);
    //         }

    //        // Only Real Estate companies are supported for login right now
    //         $realEstateCompanies = $companies->filter(
    //             fn ($company) => $this->isRealEstateIndustry($company)
    //         )->values();
    //         if ($realEstateCompanies->isEmpty()) {
    //             return $this->industryNotAvailableResponse();
    //         }

    //         // If admin has 2 or more companies: require company selection popup
    //         $selectionToken = Str::random(64);
    //         $cacheKey = 'login_company:'.hash('sha256', $selectionToken);

    //         Cache::put(
    //             $cacheKey,
    //             [
    //                 'user_id' => $user->id,
    //                 'remember_me' => $rememberMe,
    //             ],
    //             now()->addMinutes(10)
    //         );

    //         return response()->json([
    //             'message' => 'Please select a company to continue.',
    //             'requires_company_selection' => true,
    //             'company_selection_token' => $selectionToken,
    //             'companies' => $realEstateCompanies->map(fn ($company) => [
    //                 'id' => $company->id,
    //                 'name' => $company->name,
    //                 'code' => $company->code ?? null,
    //                 'industry' => $company->industry ?? null,
    //             ])->values(),
    //         ]);
    //     }

    //     return response()->json([
    //         'message' => 'Your account role is not authorized to log in.',
    //     ], 403);
    // }

    private function completeLogin(
        User $user,
        bool $rememberMe,
        Request $request
    ): JsonResponse {
        $normalizedType = strtolower(
            str_replace(' ', '_', (string) $user->user_type)
        );

        if ($normalizedType === 'super_admin') {
            return $this->issueLoginResponse(
                $user,
                null,
                $rememberMe,
                $request
            );
        }

        if ($normalizedType !== 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Your account role is not authorized to log in.',
            ], 403);
        }

        // Get every active company this admin is authorized to access.
        $companies = $this->getEligibleCompanies($user)->values();

        if ($companies->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to any active company.',
                'code' => 'no_active_company',
            ], 403);
        }

        // If there is only one company, validate its industry before login.
        if ($companies->count() === 1) {
            $company = $companies->first();

            if (! $this->isRealEstateIndustry($company)) {
                return $this->industryNotAvailableResponse();
            }

            return $this->issueLoginResponse(
                $user,
                $company,
                $rememberMe,
                $request
            );
        }

        // Multiple companies: show ALL eligible companies.
        $selectionToken = Str::random(64);

        $cacheKey = 'login_company:'.hash(
            'sha256',
            $selectionToken
        );

        Cache::put(
            $cacheKey,
            [
                'user_id' => $user->id,
                'remember_me' => $rememberMe,
                'allowed_company_ids' => $companies
                    ->pluck('id')
                    ->values()
                    ->all(),
            ],
            now()->addMinutes(10)
        );

        return response()->json([
            'success' => true,
            'message' => 'Please select a company to continue.',
            'requires_company_selection' => true,
            'company_selection_token' => $selectionToken,
            'companies' => $companies->map(fn ($company) => [
                'id' => $company->id,
                'name' => $company->name,
                'code' => $company->code ?? null,
                'industry' => $company->industry ?? null,
            ])->values(),
        ]);
    }

    /**
     * Issue authenticated Sanctum token and user/company payload.
     */
    private function issueLoginResponse(
        User $user,
        ?Company $company,
        bool $rememberMe,
        Request $request
    ): JsonResponse {
        $user->update([
            'last_login_at' => now(),
        ]);

        ActivityLog::create([
            'user_id' => $user->id,
            'module' => 'Authentication',
            'action' => 'login',
            'description' => $company
                ? $user->name.' logged into company '.$company->name.'.'
                : $user->name.' logged into the platform.',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => [
                'login_type' => $user->user_type,
                'two_factor' => (bool) $user->two_factor_enabled,
                'company_id' => $company?->id,
                'company_name' => $company?->name,
            ],
        ]);

        $accessToken = $user->createToken('api-token');
        $accessToken->accessToken->forceFill([
            'last_activity_at' => now(),
        ])->save();

        $token = $accessToken->plainTextToken;

        $response = [
            'message' => 'Login successful.',
            'token' => $token,
            'token_type' => 'Bearer',
            'remember_me' => $rememberMe,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'user_type' => $user->user_type,
                'status' => $user->status,
                'phone' => $user->phone,
                'location' => $user->location,
                'avatar' => $user->avatar,
                'last_login_at' => $user->last_login_at,
            ],
        ];

        if ($company) {
            $response['company'] = [
                'id' => $company->id,
                'name' => $company->name,
                'code' => $company->code ?? null,
                'industry' => $company->industry ?? null,
                'logo_url' => $company->logo_path ?? null,
                'database' => $company->database ?? null,
            ];
        }

        return response()->json($response);
    }

    /**
     * Select company for admin login when multiple companies exist.
     */
    public function selectCompany(Request $request): JsonResponse
    {

        $request->validate([
            'company_id' => ['required', 'integer'],
            'company_selection_token' => ['nullable', 'string'],
        ]);

        $user = null;
        $rememberMe = false;

        if ($request->filled('company_selection_token')) {
            $selectionToken = (string) $request->input('company_selection_token');
            $cacheKey = 'login_company:'.hash('sha256', $selectionToken);
            $challenge = Cache::get($cacheKey);

            if (! $challenge) {
                return response()->json([
                    'message' => 'Your company selection session has expired. Please log in again.',
                ], 422);
            }

            $user = User::where('id', $challenge['user_id'])
                ->where('status', 'active')
                ->first();

            $rememberMe = (bool) ($challenge['remember_me'] ?? false);

            if (! $user) {
                Cache::forget($cacheKey);

                return response()->json([
                    'message' => 'Unable to complete company authentication.',
                ], 422);
            }

            Cache::forget($cacheKey);
        } else {
            $user = $request->user();
        }

        if (! $user) {
            return response()->json([
                'message' => 'Unauthenticated or invalid session.',
            ], 401);
        }

        $companies = $this->getEligibleCompanies($user);

        $company = $companies->firstWhere(
            'id',
            (int) $request->input('company_id')
        );

        if (! $company) {
            return response()->json([
                'message' => 'You do not have access to this company.',
            ], 403);
        }

        // Check industry BEFORE issuing the login token.
        if (! $this->isRealEstateIndustry($company)) {
            return $this->industryNotAvailableResponse();
        }

        return $this->issueLoginResponse(
            $user,
            $company,
            $rememberMe,
            $request
        );

    }

    private function isRealEstateIndustry(?Company $company): bool
    {
        if (! $company) {
            return false;
        }

        $industry = strtolower(trim((string) ($company->industry ?? '')));

        return in_array($industry, [
            'real estate',
            'realestate',
            'real-estate',
        ], true);
    }

    private function industryNotAvailableResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'This company industry is under maintenance. Currently only Real Estate companies are supported. Additional industries will be available soon.',
            'code' => 'industry_not_available',
        ], 403);
    }

    public function loginSettings(): JsonResponse
    {
        $securitySettings = $this->securitySettingService
            ->getSecuritySettings();

        return response()->json([
            'data' => [
                'remember_me' => (bool) $securitySettings->remember_me,
            ],
        ]);
    }

    /**
     * Get companies the admin is currently allowed to access.
     */
    private function getEligibleCompanies(User $user)
    {
        $query = Company::query()
            ->where('companies.status', 'active')
            ->whereHas('users', function ($query) use ($user) {
                $query->where('users.id', $user->id)
                    ->where(function ($q) {
                        $q->where('company_user_access.role', 'admin')
                            ->orWhere('company_user_access.role', 'Admin');
                    })
                    ->where('company_user_access.status', 'active');
            });

        return $query->select([
            'companies.id',
            'companies.name',
            'companies.code',
            'companies.industry',
            'companies.logo_path',
        ])
            ->when(Schema::hasColumn('companies', 'database'), function ($q) {
                $q->addSelect('companies.database');
            })
            ->get();
    }

    // details of login user function
    public function user(Request $request): JsonResponse
    {
        $user = $request->user();
        $fileStorageSettings = $this->fileStorageSettingService
            ->getFileStorageSettings();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'user_type' => $user->user_type,
                'status' => $user->status,
                'phone' => $user->phone,
                'location' => $user->location,
                'avatar' => $user->avatar,
                'avatar_upload_settings' => [
                    'max_upload_size' => $fileStorageSettings->max_upload_size,
                    'allowed_file_types' => $fileStorageSettings->allowed_file_types,
                ],
                'last_login_at' => $user->last_login_at,
                'created_at' => $user->created_at,
            ],
        ]);
    }

    // logout  function
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        /*
        |--------------------------------------------------------------------------
        | Store Logout Activity
        |--------------------------------------------------------------------------
        */

        if ($user) {
            ActivityLog::create([
                'user_id' => $user->id,
                'module' => 'Authentication',
                'action' => 'logout',
                'description' => $user->name.' logged out of the platform.',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    // user activity logs function
    public function activities(Request $request): JsonResponse
    {
        $activityRecords = ActivityLog::where('user_id', $request->user()->id)
            ->whereBetween('created_at', [
                today()->subDay()->startOfDay(),
                today()->endOfDay(),
            ])
            ->latest()
            ->get([
                'id',
                'module',
                'action',
                'description',
                'created_at',
            ]);

        $activities = collect();

        foreach ($activityRecords as $activity) {
            $group = $activities->first(function (ActivityLog $groupedActivity) use ($activity): bool {
                return $groupedActivity->action === $activity->action &&
                    $groupedActivity->created_at->isSameDay($activity->created_at) &&
                    $groupedActivity->created_at->diffInMinutes($activity->created_at) < 30;
            });

            if ($group) {
                $group->occurrence_count++;
                $group->description = $activity->description.' ('.$group->occurrence_count.' times within 30 minutes.)';

                continue;
            }

            $activity->occurrence_count = 1;
            $activities->push($activity);
        }

        $activities = $activities
            ->take(8)
            ->values();

        return response()->json([
            'activities' => $activities,
        ]);
    }

    /**
     * Update logged-in user's profile.
     */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();

        // Keep old values for activity log
        $oldValues = [
            'name' => $user->name,
            'phone' => $user->phone,
            'location' => $user->location,
            'avatar' => $user->avatar,
        ];

        $avatarPath = $user->avatar;

        if ($request->hasFile('avatar')) {
            File::ensureDirectoryExists(public_path('profile-images'));

            if ($user->avatar && str_starts_with($user->avatar, '/profile-images/')) {
                File::delete(public_path(ltrim($user->avatar, '/')));
            }

            $avatar = $request->file('avatar');
            $avatarName = 'user_'.$user->id.'_'.time().'.'.$avatar->extension();
            $avatar->move(public_path('profile-images'), $avatarName);
            $avatarPath = '/profile-images/'.$avatarName;
        }

        // Update profile
        $user->update([
            'name' => $request->validated('name'),
            'phone' => $request->validated('phone'),
            'location' => $request->validated('location'),
            'avatar' => $avatarPath,
        ]);

        // New values for activity log
        $newValues = [
            'name' => $user->name,
            'phone' => $user->phone,
            'location' => $user->location,
            'avatar' => $user->avatar,
        ];

        // Create activity log
        ActivityLog::create([
            'user_id' => $user->id,
            'module' => 'Profile',
            'action' => 'profile_updated',
            'description' => $user->name.' updated profile information.',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);

        return response()->json([
            'message' => 'Profile updated successfully.',

            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'user_type' => $user->user_type,
                'status' => $user->status,
                'phone' => $user->phone,
                'location' => $user->location,
                'avatar' => $user->avatar,
                'last_login_at' => $user->last_login_at,
                'created_at' => $user->created_at,
            ],
        ]);
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        $securitySettings = $this->securitySettingService
            ->getSecuritySettings();

        $user->update([
            'password' => $request->validated('new_password'),
        ]);

        /*
        |--------------------------------------------------------------------------
        | Logout all sessions after password change
        |--------------------------------------------------------------------------
        */

        if ((bool) $securitySettings->logout_sessions_after_password_change) {
            $user->tokens()->delete();
        }

        ActivityLog::create([
            'user_id' => $user->id,
            'module' => 'Profile',
            'action' => 'password_changed',
            'description' => $user->name.' changed account password.',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'message' => 'Password updated successfully.',
            'force_logout' => (bool) $securitySettings->logout_sessions_after_password_change,
        ]);
    }

    public function verifyLoginTwoFactor(
        Request $request
    ): JsonResponse {

        /*
        |--------------------------------------------------------------------------
        | Validate Request
        |--------------------------------------------------------------------------
        */

        $request->validate([
            'two_factor_token' => [
                'required',
                'string',
            ],

            'code' => [
                'required',
                'digits:6',
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | Get Challenge
        |--------------------------------------------------------------------------
        */

        $twoFactorToken = $request->input('two_factor_token');

        $challengeKey = 'login_2fa:'.
            hash('sha256', $twoFactorToken);

        $challenge = Cache::get($challengeKey);

        /*
        |--------------------------------------------------------------------------
        | Challenge Expired / Invalid
        |--------------------------------------------------------------------------
        */

        if (! $challenge) {

            return response()->json([
                'message' => 'Your two-factor authentication session has expired. Please log in again.',
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Find User
        |--------------------------------------------------------------------------
        */

        $user = User::where('id', $challenge['user_id'])
            ->where('status', 'active')
            ->first();

        if (! $user) {

            Cache::forget($challengeKey);

            return response()->json([
                'message' => 'Unable to complete authentication.',
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Make Sure 2FA Is Still Enabled
        |--------------------------------------------------------------------------
        */

        if (! $user->two_factor_enabled) {

            Cache::forget($challengeKey);

            return response()->json([
                'message' => 'Two-factor authentication is not enabled for this account.',
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Verify Authenticator Code
        |--------------------------------------------------------------------------
        */

        $isValid = $this->twoFactorAuthenticationService
            ->verifyCode(
                $user,
                $request->input('code')
            );

        if (! $isValid) {

            return response()->json([
                'message' => 'Invalid authentication code. Please enter the current 6-digit code from your authenticator app.',
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | One-Time Challenge
        |--------------------------------------------------------------------------
        |
        | Delete it after successful verification.
        |
        */

        Cache::forget($challengeKey);

        /*
        |--------------------------------------------------------------------------
        | Complete Login
        |--------------------------------------------------------------------------
        */

        return $this->completeLogin(
            $user,
            (bool) ($challenge['remember_me'] ?? false),
            $request
        );
    }

    // 2FA set up

    public function setupTwoFactor(): JsonResponse
    {
        $user = request()->user();

        $securitySettings = $this->securitySettingService
            ->getSecuritySettings();

        if (! $securitySettings->allow_user_two_factor) {
            return response()->json([
                'message' => 'Two-factor authentication is currently disabled by the administrator.',
            ], 403);
        }

        if ($user->two_factor_enabled) {
            return response()->json([
                'message' => 'Two-factor authentication is already enabled.',
            ], 422);
        }

        $data = $this->twoFactorAuthenticationService
            ->setup($user);

        return response()->json([
            'message' => 'Two-factor authentication setup started.',
            'data' => [
                'secret' => $data['secret'],
                'qr_code_url' => $data['qr_code_url'],
            ],
        ]);
    }

    public function confirmTwoFactor(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'digits:6'],
        ]);

        $user = $request->user();

        $securitySettings = $this->securitySettingService
            ->getSecuritySettings();

        if (! $securitySettings->allow_user_two_factor) {
            return response()->json([
                'message' => 'Two-factor authentication is currently disabled by the administrator.',
            ], 403);
        }

        if (! $user->two_factor_secret) {
            return response()->json([
                'message' => 'Two-factor authentication setup has not been started.',
            ], 422);
        }

        if ($user->two_factor_enabled) {
            return response()->json([
                'message' => 'Two-factor authentication is already enabled.',
            ], 422);
        }

        $isValid = $this->twoFactorAuthenticationService->verifyCode(
            $user,
            $request->input('code')
        );

        if (! $isValid) {
            return response()->json([
                'message' => 'Invalid authentication code. Please enter the current 6-digit code from your authenticator app.',
            ], 422);
        }

        $user->update([
            'two_factor_enabled' => true,
            'two_factor_confirmed_at' => now(),
        ]);

        return response()->json([
            'message' => 'Two-factor authentication enabled successfully.',
            'data' => [
                'two_factor_enabled' => true,
                'two_factor_confirmed_at' => $user->two_factor_confirmed_at,
            ],
        ]);
    }
}
