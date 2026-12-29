<?php

namespace App\Http\Controllers\Api\v1\Auth;

use App\Http\Controllers\Controller;
use App\Mail\VerifyEmailOtpMail;
use App\Models\AppSetting;
use App\Models\User;
use App\Models\UserLoginLog;
use App\Models\Wallet;
use App\Rules\NotDisposableEmail;
use App\Services\TermiiService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    /**
     * Standardized JSON Response Helper.
     * Guarantees 'status' is strictly a boolean (true/false) across all responses.
     */
    protected function jsonResponse(bool $status, string $message, $data = null, int $code = 200, $errors = null): JsonResponse
    {
        $response = [
            'status'  => $status,
            'message' => $message,
        ];

        if ($data !== null) {
            $response['data'] = $data;
        }

        if ($errors !== null) {
            $response['errors'] = $errors;
        }

        return response()->json($response, $code);
    }

    /**
     * Register a new user account via API.
     * POST /api/v1/auth/register
     */
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name'          => [
                'required',
                'string',
                'min:5',
                'max:100',
                'regex:/^[a-zA-Z]+([\'\-\s][a-zA-Z]+)+$/',
                function ($attribute, $value, $fail) {
                    $trimmed = trim(preg_replace('/\s+/', ' ', $value));
                    $parts   = explode(' ', $trimmed);

                    if (count($parts) < 2) {
                        $fail('Please enter your full name (both first name and last name).');
                        return;
                    }

                    foreach ($parts as $part) {
                        $clean = preg_replace('/[\'\-]/', '', $part);
                        if (strlen($clean) < 2) {
                            $fail('Each part of your name must be at least 2 letters long.');
                            return;
                        }
                        if (preg_match('/(.)\1{2,}/i', $clean)) {
                            $fail('Please enter a valid full name.');
                            return;
                        }
                    }
                },
            ],
            'email'         => ['required', 'string', 'email', 'max:255', 'unique:users,email', new NotDisposableEmail()],
            'phone'         => ['required', 'string', 'max:20', 'unique:users,phone'],
            'password'      => ['required', 'string', 'min:8', 'confirmed'],
            'referral_code' => ['nullable', 'string', 'exists:users,referral_code'],
        ], [
            'name.required' => 'Your full name is required.',
            'name.min'      => 'Your full name must be at least 5 characters long.',
            'name.regex'    => 'Please enter a valid full name using letters only (first name and last name).',
        ]);

        if ($validator->fails()) {
            return $this->jsonResponse(false, 'Validation failed.', null, 422, $validator->errors());
        }

        $referrer = null;
        if ($request->filled('referral_code')) {
            $referrer = User::where('referral_code', $request->referral_code)->first();
        }

        // Generate unique username
        $baseUsername = Str::slug(explode(' ', $request->name)[0]);
        $username = $baseUsername;
        $counter = 1;
        while (User::where('username', $username)->exists()) {
            $username = $baseUsername . $counter++;
        }

        // Generate unique referral code
        do {
            $refCode = strtoupper(Str::random(8));
        } while (User::where('referral_code', $refCode)->exists());

        $user = User::create([
            'name'          => $request->name,
            'username'      => $username,
            'email'         => $request->email,
            'phone'         => $request->phone,
            'password'      => Hash::make($request->password),
            'user_type'     => 'normal',
            'is_admin'      => false,
            'is_active'     => true,
            'referral_code' => $refCode,
            'referred_by'   => $referrer ? $referrer->referral_code : null,
        ]);

        // Create Wallet
        Wallet::create([
            'user_id'      => $user->id,
            'balance'      => 0.00,
            'total_funded' => 0.00,
            'total_spent'  => 0.00,
        ]);

        $emailVerificationRequired = AppSetting::get('email_verification', '1') === '1';

        if ($emailVerificationRequired) {
            $emailOtp = (string) random_int(100000, 999999);
            Cache::put('api_email_otp_' . $user->id, $emailOtp, now()->addMinutes(15));
            Cache::forget('api_otp_attempts_' . $user->id);
            
            try {
                Mail::to($user->email)->send(new VerifyEmailOtpMail($user, $emailOtp));
            } catch (\Exception $e) {
                Log::error('[API Register Email Error] ' . $e->getMessage());
            }

            Log::info('[API Register OTP] Verification code dispatched', ['user_id' => $user->id]);

            return $this->jsonResponse(true, 'Registration successful. A 6-digit verification code has been sent to your email address.', [
                'user_id'                     => $user->id,
                'email'                       => $user->email,
                'requires_email_verification' => true,
                'user'                        => $user->load('wallet'),
            ], 201);
        } else {
            $user->forceFill(['email_verified_at' => now()])->save();
            $token = $user->createToken('mobile-app')->plainTextToken;

            return $this->jsonResponse(true, 'Registration successful.', [
                'token'                       => $token,
                'requires_email_verification' => false,
                'user'                        => $user->load('wallet'),
            ], 201);
        }
    }

    /**
     * Unified OTP Verification logic used by both verifyOtp and verifyEmailOtp.
     */
    protected function processOtpVerification(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'email'   => ['nullable', 'string'],
            'phone'   => ['nullable', 'string'],
            'login'   => ['nullable', 'string'],
            'otp'     => ['required'],
        ]);

        if ($validator->fails()) {
            return $this->jsonResponse(false, 'Validation failed.', null, 422, $validator->errors());
        }

        $submittedOtp = trim((string) $request->input('otp'));

        // Locate User
        $user = null;
        if ($request->filled('user_id')) {
            $user = User::find($request->user_id);
        } elseif ($request->filled('email')) {
            $user = User::where('email', $request->email)->first();
        } elseif ($request->filled('phone')) {
            $user = User::where('phone', $request->phone)->first();
        } elseif ($request->filled('login')) {
            $loginVal = $request->input('login');
            $user = User::where('email', $loginVal)
                ->orWhere('phone', $loginVal)
                ->orWhere('username', $loginVal)
                ->first();
        }

        if (!$user) {
            return $this->jsonResponse(false, 'User account not found. Please provide a valid user_id, email, or phone.', null, 404);
        }

        // Check across all possible cache keys for this user
        $emailOtpKey    = 'api_email_otp_' . $user->id;
        $loginOtpKey    = 'api_login_otp_' . $user->id;
        $phoneOtpKey    = 'phone_otp_' . $user->id;
        $webLoginOtpKey = 'login_otp_' . $user->id;

        $cachedEmailOtp    = Cache::get($emailOtpKey);
        $cachedLoginOtp    = Cache::get($loginOtpKey);
        $cachedPhoneOtp    = Cache::get($phoneOtpKey);
        $cachedWebLoginOtp = Cache::get($webLoginOtpKey);

        $matched = false;

        if ($cachedEmailOtp && hash_equals(trim((string) $cachedEmailOtp), $submittedOtp)) {
            $matched = true;
            Cache::forget($emailOtpKey);
        }

        if ($cachedLoginOtp && hash_equals(trim((string) $cachedLoginOtp), $submittedOtp)) {
            $matched = true;
            Cache::forget($loginOtpKey);
        }

        if ($cachedPhoneOtp && hash_equals(trim((string) $cachedPhoneOtp), $submittedOtp)) {
            $matched = true;
            Cache::forget($phoneOtpKey);
            $user->phone_verified_at = now();
        }

        if ($cachedWebLoginOtp && hash_equals(trim((string) $cachedWebLoginOtp), $submittedOtp)) {
            $matched = true;
            Cache::forget($webLoginOtpKey);
        }

        $attemptKey = 'api_otp_attempts_' . $user->id;
        if (!$matched) {
            $attempts = ((int) Cache::get($attemptKey, 0)) + 1;
            if ($attempts >= 5) {
                Cache::forget($emailOtpKey);
                Cache::forget($loginOtpKey);
                Cache::forget($phoneOtpKey);
                Cache::forget($webLoginOtpKey);
                Cache::forget($attemptKey);
                Log::warning('[API OTP Locked] Active OTP invalidated after repeated failures', ['user_id' => $user->id]);
                return $this->jsonResponse(false, 'Too many invalid verification attempts. Please request a new code.', null, 429);
            }
            Cache::put($attemptKey, $attempts, now()->addMinutes(15));
            Log::warning('[API OTP Verify Failed]', ['user_id' => $user->id, 'attempts' => $attempts]);
            return $this->jsonResponse(false, 'Invalid or expired verification code.', null, 400);
        }
        Cache::forget($attemptKey);

        // Mark email as verified if unverified
        if (!$user->hasVerifiedEmail()) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        // Issue fresh Sanctum access token
        $token = $user->createToken('mobile-app')->plainTextToken;

        UserLoginLog::record([
            'user_id'           => $user->id,
            'email_or_username' => $user->email,
            'channel'           => 'mobile',
            'status'            => 'success',
        ]);

        Log::info("[API OTP Verified Success] User ID: {$user->id} ({$user->email})");

        return $this->jsonResponse(true, 'OTP verified successfully.', [
            'token' => $token,
            'user'  => $user->load('wallet'),
        ]);
    }

    /**
     * Verify 6-digit Email OTP via API.
     * POST /api/v1/auth/verify-email-otp
     */
    public function verifyEmailOtp(Request $request): JsonResponse
    {
        return $this->processOtpVerification($request);
    }

    /**
     * Resend 6-digit Email OTP via API.
     * POST /api/v1/auth/resend-email-otp
     */
    public function resendEmailOtp(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'email'   => ['nullable', 'email', 'exists:users,email'],
            'phone'   => ['nullable', 'string', 'exists:users,phone'],
            'login'   => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return $this->jsonResponse(false, 'Validation failed.', null, 422, $validator->errors());
        }

        $user = null;
        if ($request->filled('user_id')) {
            $user = User::find($request->user_id);
        } elseif ($request->filled('email')) {
            $user = User::where('email', $request->email)->first();
        } elseif ($request->filled('phone')) {
            $user = User::where('phone', $request->phone)->first();
        } elseif ($request->filled('login')) {
            $loginVal = $request->input('login');
            $user = User::where('email', $loginVal)
                ->orWhere('phone', $loginVal)
                ->orWhere('username', $loginVal)
                ->first();
        }

        if (!$user) {
            return $this->jsonResponse(false, 'User account not found.', null, 404);
        }

        if ($user->hasVerifiedEmail()) {
            return $this->jsonResponse(false, 'Your email address is already verified.', null, 400);
        }

        $emailOtp = (string) random_int(100000, 999999);
        Cache::put('api_email_otp_' . $user->id, $emailOtp, now()->addMinutes(15));
        Cache::forget('api_otp_attempts_' . $user->id);

        try {
            Mail::to($user->email)->send(new VerifyEmailOtpMail($user, $emailOtp));
        } catch (\Exception $e) {
            Log::error('[API Resend Email Error] ' . $e->getMessage());
        }

        Log::info('[API Resend OTP] Verification code dispatched', ['user_id' => $user->id]);

        return $this->jsonResponse(true, 'A new 6-digit verification code has been sent to your email address.');
    }

    /**
     * User Login via API.
     * POST /api/v1/auth/login
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'login'    => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return $this->jsonResponse(false, 'Validation failed.', null, 422, $validator->errors());
        }

        $login = $request->input('login');
        $user = User::where('email', $login)
            ->orWhere('phone', $login)
            ->orWhere('username', $login)
            ->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            UserLoginLog::record([
                'email_or_username' => $login,
                'channel'           => 'mobile',
                'status'            => 'failed',
                'failure_reason'    => 'Invalid login credentials',
            ]);
            return $this->jsonResponse(false, 'Invalid login credentials.', null, 401);
        }

        if (!$user->is_active) {
            UserLoginLog::record([
                'user_id'           => $user->id,
                'email_or_username' => $login,
                'channel'           => 'mobile',
                'status'            => 'failed',
                'failure_reason'    => 'Account deactivated',
            ]);
            return $this->jsonResponse(false, 'Your account is deactivated. Please contact support.', null, 403);
        }

        // 1. Enforce Email Verification if globally enabled
        $emailVerificationRequired = AppSetting::get('email_verification', '1') === '1';
        if ($emailVerificationRequired && !$user->hasVerifiedEmail()) {
            $emailOtp = Cache::get('api_email_otp_' . $user->id);
            if (!$emailOtp) {
                $emailOtp = (string) random_int(100000, 999999);
                Cache::put('api_email_otp_' . $user->id, $emailOtp, now()->addMinutes(15));
                Cache::forget('api_otp_attempts_' . $user->id);
                try {
                    Mail::to($user->email)->send(new VerifyEmailOtpMail($user, $emailOtp));
                } catch (\Exception $e) {
                    Log::error('[API Login Mail Error] ' . $e->getMessage());
                }
                Log::info('[API Login Unverified OTP] Verification code dispatched', ['user_id' => $user->id]);
            }

            return $this->jsonResponse(false, 'Email verification required. Please verify your email address to continue.', [
                'requires_email_verification' => true,
                'user_id'                     => $user->id,
                'email'                       => $user->email,
            ], 403);
        }

        // 2. Check if SMS/Login OTP verification is globally required
        $otpRequired = AppSetting::get('otp_verification', '0') === '1';

        if ($otpRequired) {
            $otp = (string) random_int(100000, 999999);
            cache()->put('api_login_otp_' . $user->id, $otp, now()->addMinutes(10));
            Cache::forget('api_otp_attempts_' . $user->id);
            Log::info('[API Login SMS OTP] Login verification code dispatched', ['user_id' => $user->id]);

            // Send OTP via SMS
            $message = "Your " . AppSetting::get('site_name', 'PayPulse') . " login verification code is: " . $otp;
            TermiiService::sendSms($user->phone, $message);

            UserLoginLog::record([
                'user_id'           => $user->id,
                'email_or_username' => $user->email,
                'channel'           => 'mobile',
                'status'            => 'otp_pending',
            ]);

            return $this->jsonResponse(true, 'OTP verification required.', [
                'requires_otp' => true,
                'user_id'      => $user->id,
            ]);
        }

        $token = $user->createToken('mobile-app')->plainTextToken;

        UserLoginLog::record([
            'user_id'           => $user->id,
            'email_or_username' => $user->email,
            'channel'           => 'mobile',
            'status'            => 'success',
        ]);

        return $this->jsonResponse(true, 'Login successful.', [
            'requires_otp' => false,
            'token'        => $token,
            'user'         => $user->load('wallet'),
        ]);
    }

    /**
     * Verify Login OTP.
     * POST /api/v1/auth/verify-otp
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        return $this->processOtpVerification($request);
    }

    /**
     * Resend Login OTP.
     * POST /api/v1/auth/resend-otp
     */
    public function resendOtp(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'email'   => ['nullable', 'email', 'exists:users,email'],
            'phone'   => ['nullable', 'string', 'exists:users,phone'],
            'login'   => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return $this->jsonResponse(false, 'Validation failed.', null, 422, $validator->errors());
        }

        $user = null;
        if ($request->filled('user_id')) {
            $user = User::find($request->user_id);
        } elseif ($request->filled('email')) {
            $user = User::where('email', $request->email)->first();
        } elseif ($request->filled('phone')) {
            $user = User::where('phone', $request->phone)->first();
        } elseif ($request->filled('login')) {
            $loginVal = $request->input('login');
            $user = User::where('email', $loginVal)
                ->orWhere('phone', $loginVal)
                ->orWhere('username', $loginVal)
                ->first();
        }

        if (!$user) {
            return $this->jsonResponse(false, 'User account not found.', null, 404);
        }

        $otp = (string) random_int(100000, 999999);
        cache()->put('api_login_otp_' . $user->id, $otp, now()->addMinutes(10));
        Cache::forget('api_otp_attempts_' . $user->id);
        Log::info('[API Resend SMS OTP] Login verification code dispatched', ['user_id' => $user->id]);

        $message = "Your " . AppSetting::get('site_name', 'PayPulse') . " login verification code is: " . $otp;
        TermiiService::sendSms($user->phone, $message);

        return $this->jsonResponse(true, 'A new OTP code has been sent to your phone number.');
    }

    /**
     * Request Forgot Password link.
     * POST /api/v1/auth/forgot-password
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
        ]);

        if ($validator->fails()) {
            return $this->jsonResponse(false, 'Validation failed.', null, 422, $validator->errors());
        }

        $status = Password::sendResetLink($request->only('email'));

        if ($status === Password::RESET_LINK_SENT) {
            return $this->jsonResponse(true, 'Password reset link sent to your email.');
        }

        return $this->jsonResponse(false, 'Unable to send password reset link.', null, 400);
    }

    /**
     * Reset Password.
     * POST /api/v1/auth/reset-password
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'token'    => ['required', 'string'],
            'email'    => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if ($validator->fails()) {
            return $this->jsonResponse(false, 'Validation failed.', null, 422, $validator->errors());
        }

        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function ($user, $password) {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();
        });

        if ($status === Password::PASSWORD_RESET) {
            return $this->jsonResponse(true, 'Password reset successfully.');
        }

        return $this->jsonResponse(false, 'Failed to reset password. Invalid or expired token.', null, 400);
    }

    /**
     * Get Authenticated User Profile & Wallet Details.
     * GET /api/v1/auth/me
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('wallet');

        return $this->jsonResponse(true, 'User profile fetched successfully.', [
            'user'   => $user,
            'wallet' => $user->wallet,
        ]);
    }

    /**
     * Revoke Current Access Token (Logout).
     * POST /api/v1/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->jsonResponse(true, 'Logged out successfully.');
    }

    /**
     * Authenticate or Register via Google OAuth (Mobile API).
     * POST /api/v1/auth/google
     */
    public function googleAuth(Request $request): JsonResponse
    {
        if (AppSetting::get('google_auth_status', '1') === '0') {
            return $this->jsonResponse(false, 'Google authentication is currently disabled.', null, 403);
        }

        $validator = Validator::make($request->all(), [
            'id_token'     => ['required_without:access_token', 'nullable', 'string'],
            'access_token' => ['required_without:id_token', 'nullable', 'string'],
            'device_name'  => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return $this->jsonResponse(false, 'A valid Google id_token or access_token is required.', null, 422, $validator->errors());
        }

        // Dynamically set Socialite config from AppSetting if present
        $clientId     = AppSetting::get('google_client_id') ?: config('services.google.client_id');
        $clientSecret = AppSetting::get('google_client_secret') ?: config('services.google.client_secret');
        if ($clientId) {
            config(['services.google.client_id' => $clientId]);
        }
        if ($clientSecret) {
            config(['services.google.client_secret' => $clientSecret]);
        }

        $email         = null;
        $googleId      = null;
        $name          = $request->input('name');
        $emailVerified = false;

        if ($request->filled('id_token')) {
            try {
                $verifyResponse = \Illuminate\Support\Facades\Http::timeout(10)
                    ->get('https://oauth2.googleapis.com/tokeninfo', [
                        'id_token' => $request->input('id_token'),
                    ]);

                if (!$verifyResponse->successful()) {
                    return $this->jsonResponse(false, 'Invalid or expired Google ID token.', null, 401);
                }

                $tokenData     = $verifyResponse->json() ?? [];
                $email         = $tokenData['email'] ?? null;
                $googleId      = $tokenData['sub'] ?? null;
                $name          = $tokenData['name'] ?? $name;
                $emailVerified = filter_var($tokenData['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
            } catch (\Throwable $e) {
                Log::error('Google ID Token verification exception: ' . $e->getMessage());
                return $this->jsonResponse(false, 'Unable to verify Google token with Google servers.', null, 401);
            }
        } elseif ($request->filled('access_token')) {
            try {
                $userInfoResponse = \Illuminate\Support\Facades\Http::withToken($request->input('access_token'))
                    ->timeout(10)
                    ->get('https://www.googleapis.com/oauth2/v3/userinfo');

                if (!$userInfoResponse->successful()) {
                    return $this->jsonResponse(false, 'Invalid or expired Google access token.', null, 401);
                }

                $userInfo      = $userInfoResponse->json() ?? [];
                $email         = $userInfo['email'] ?? null;
                $googleId      = $userInfo['sub'] ?? null;
                $name          = $userInfo['name'] ?? $name;
                $emailVerified = filter_var($userInfo['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
            } catch (\Throwable $e) {
                Log::error('Google Access Token verification exception: ' . $e->getMessage());
                return $this->jsonResponse(false, 'Unable to verify Google access token.', null, 401);
            }
        }

        if (empty($email) || empty($googleId) || !$emailVerified) {
            return $this->jsonResponse(false, 'Verified Google email and Google ID are required.', null, 401);
        }

        $user = User::where('google_id', $googleId)->first()
            ?? User::where('email', $email)->first();

        $isNewUser = false;
        if ($user) {
            // Never allow a different Google identity to silently take over an already-bound account
            if (!empty($user->google_id) && $user->google_id !== (string) $googleId) {
                return $this->jsonResponse(false, 'This email is already linked to a different Google account.', null, 401);
            }

            // Never allow privileged admin accounts to be linked/signed in via mobile Google OAuth email lookup
            if ($user->isAdmin() && empty($user->google_id)) {
                return $this->jsonResponse(false, 'Administrator accounts must sign in with password.', null, 403);
            }

            $dirty = false;
            if (!$user->google_id) {
                $user->google_id = (string) $googleId;
                $dirty = true;
            }
            if (empty($user->referral_code)) {
                do {
                    $refCode = strtoupper(Str::random(8));
                } while (User::where('referral_code', $refCode)->exists());
                $user->referral_code = $refCode;
                $dirty = true;
            }
            if ($dirty) {
                $user->save();
            }
            if (!$user->wallet) {
                $user->wallet()->create([
                    'balance'      => 0.00,
                    'total_funded' => 0.00,
                    'total_spent'  => 0.00,
                ]);
            }
        } else {
            $isNewUser = true;
            $baseUsername = Str::slug(explode('@', $email)[0], '');
            $username = $baseUsername;
            while (User::where('username', $username)->exists()) {
                $username = $baseUsername . rand(100, 999);
            }

            do {
                $refCode = strtoupper(Str::random(8));
            } while (User::where('referral_code', $refCode)->exists());

            $referrerCode = null;
            if ($request->filled('referral_code')) {
                $validReferrer = User::where('referral_code', strtoupper(trim($request->referral_code)))->first();
                if ($validReferrer) {
                    $referrerCode = $validReferrer->referral_code;
                }
            }

            $user = User::create([
                'name'              => $name ?: 'Google User',
                'username'          => $username,
                'email'             => $email,
                'google_id'         => $googleId,
                'email_verified_at' => now(),
                'is_active'         => true,
                'user_type'         => 'normal',
                'referral_code'     => $refCode,
                'referred_by'       => $referrerCode,
            ]);

            $user->wallet()->create([
                'balance'      => 0.00,
                'total_funded' => 0.00,
                'total_spent'  => 0.00,
            ]);

            event(new Registered($user));
        }

        if (!$user->is_active) {
            return $this->jsonResponse(false, 'Your account has been deactivated. Please contact support.', null, 403);
        }

        $tokenName = $request->input('device_name', 'mobile_app');
        $token = $user->createToken($tokenName)->plainTextToken;

        $isPhoneSet = !empty($user->phone);
        $isPinSet = !empty($user->transaction_pin);
        $requiresProfileCompletion = !$isPhoneSet || !$isPinSet;

        return $this->jsonResponse(true, 'Google authentication successful.', [
            'token'                       => $token,
            'token_type'                  => 'Bearer',
            'is_new_user'                 => $isNewUser,
            'is_phone_set'                => $isPhoneSet,
            'is_pin_set'                  => $isPinSet,
            'requires_pin_setup'          => !$isPinSet,
            'requires_profile_completion' => $requiresProfileCompletion,
            'user'                        => $user->load('wallet'),
        ]);
    }

    /**
     * Complete Profile: Enter phone number and set 4-digit transaction PIN.
     * POST /api/v1/auth/complete-profile
     */
    public function completeProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $rules = [];
        if (empty($user->phone)) {
            $rules['phone'] = ['required', 'string', 'regex:/^0[789]\d{9}$/', 'unique:users,phone,' . $user->id];
        }
        if (empty($user->transaction_pin)) {
            $rules['pin'] = ['required', 'numeric', 'digits:4', 'confirmed'];
        }
        if (empty($user->referred_by)) {
            $rules['referral_code'] = ['nullable', 'string', 'max:10', 'exists:users,referral_code'];
        }

        $validator = Validator::make($request->all(), $rules, [
            'phone.required'       => 'Phone number is required.',
            'phone.regex'          => 'Please enter a valid Nigerian phone number (e.g. 08012345678).',
            'phone.unique'         => 'This phone number is already registered to another account.',
            'pin.required'         => 'Transaction PIN is required.',
            'pin.digits'           => 'Transaction PIN must be exactly 4 digits.',
            'pin.confirmed'        => 'PIN confirmation does not match.',
            'referral_code.exists' => 'The referral code entered does not exist.',
        ]);

        if ($validator->fails()) {
            return $this->jsonResponse(false, 'Validation failed.', null, 422, $validator->errors());
        }

        if (empty($user->phone) && $request->filled('phone')) {
            $user->phone = $request->phone;
            if (AppSetting::get('otp_verification', '0') === '0') {
                $user->phone_verified_at = now();
            }
        }

        if (empty($user->transaction_pin) && $request->filled('pin')) {
            $user->transaction_pin = Hash::make($request->pin);
        }

        if (empty($user->referred_by) && $request->filled('referral_code')) {
            $referrer = User::where('referral_code', strtoupper(trim($request->referral_code)))
                ->where('id', '!=', $user->id)
                ->first();
            if ($referrer) {
                $user->referred_by = $referrer->referral_code;
            }
        }

        if (empty($user->referral_code)) {
            do {
                $refCode = strtoupper(Str::random(8));
            } while (User::where('referral_code', $refCode)->exists());
            $user->referral_code = $refCode;
        }

        $user->save();

        return $this->jsonResponse(true, 'Profile completed successfully.', [
            'user'                        => $user->fresh('wallet'),
            'is_phone_set'                => !empty($user->phone),
            'is_pin_set'                  => !empty($user->transaction_pin),
            'requires_profile_completion' => false,
            'requires_pin_setup'          => false,
        ]);
    }
}
