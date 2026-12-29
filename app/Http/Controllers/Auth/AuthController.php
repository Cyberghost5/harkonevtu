<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\User;
use App\Models\UserLoginLog;
use App\Rules\NotDisposableEmail;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use App\Mail\LoginOtpMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Laravel\Socialite\Facades\Socialite;

class AuthController extends Controller
{
    // ─── Login ────────────────────────────────────────────────────────────────

    public function showLogin()
    {
        if (request()->has('ref')) {
            session(['ref_code' => strtoupper(trim(request('ref')))]);
        } elseif (request()->has('referral_code')) {
            session(['ref_code' => strtoupper(trim(request('referral_code')))]);
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'email'    => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $key = 'login_attempts:' . Str::lower($request->email) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            UserLoginLog::record([
                'email_or_username' => $request->email,
                'channel'           => 'web',
                'status'            => 'failed',
                'failure_reason'    => 'Too many login attempts',
            ]);

            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]),
            ]);
        }

        $loginInput = $request->input('email');
        $field = filter_var($loginInput, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        if (Auth::attempt([$field => $loginInput, 'password' => $request->password], $request->boolean('remember'))) {
            RateLimiter::clear($key);

            $user = Auth::user();

            if ($user && $user->is_active === false) {
                Auth::logout();
                UserLoginLog::record([
                    'user_id'           => $user->id,
                    'email_or_username' => $request->email,
                    'channel'           => 'web',
                    'status'            => 'failed',
                    'failure_reason'    => 'Account deactivated',
                ]);
                throw ValidationException::withMessages([
                    'email' => 'Your account has been deactivated. Please contact support.',
                ]);
            }

            // If OTP verification is enabled, hold off on full session auth
            if (AppSetting::get('otp_verification', '0') === '1') {
                Auth::logout();
                $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                Cache::put('login_otp_' . $user->id, $otp, now()->addMinutes(10));
                Cache::forget('login_otp_attempts_' . $user->id);
                session([
                    'login_otp_uid'      => $user->id,
                    'login_otp_remember' => $request->boolean('remember'),
                ]);
                $this->sendLoginOtpEmail($user, $otp);

                UserLoginLog::record([
                    'user_id'           => $user->id,
                    'email_or_username' => $user->email,
                    'channel'           => 'web',
                    'status'            => 'otp_pending',
                ]);

                return redirect()->route('login.otp');
            }

            $request->session()->regenerate();

            UserLoginLog::record([
                'user_id'           => $user->id,
                'email_or_username' => $user->email,
                'channel'           => 'web',
                'status'            => 'success',
            ]);

            if ($user->isSuperAdmin() || $user->isAdmin()) {
                return redirect()->intended(route('admin.dashboard'));
            }

            return redirect()->intended(route('dashboard'));
        }

        RateLimiter::hit($key);

        UserLoginLog::record([
            'email_or_username' => $request->email,
            'channel'           => 'web',
            'status'            => 'failed',
            'failure_reason'    => 'Invalid login credentials',
        ]);

        throw ValidationException::withMessages([
            'email' => __('auth.failed'),
        ]);
    }

    // ─── Register ─────────────────────────────────────────────────────────────

    public function showRegister()
    {
        // Persist referral code from URL into session so it survives the POST
        if (request()->filled('ref')) {
            session(['ref_code' => strtoupper(trim(request('ref')))]);
        }

        return view('auth.register');
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name'     => [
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
            'email'    => ['required', 'string', 'email', 'max:255', 'unique:users', new NotDisposableEmail()],
            'phone'    => ['required', 'string', 'regex:/^0[789]\d{9}$/', 'unique:users'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
            'terms'    => ['accepted'],
        ], [
            'name.required'      => 'Your full name is required.',
            'name.min'           => 'Your full name must be at least 5 characters long.',
            'name.regex'         => 'Please enter a valid full name using letters only (first name and last name).',
            'phone.regex'        => 'Please enter a valid Nigerian phone number (e.g. 08012345678).',
            'terms.accepted'     => 'You must accept the terms and conditions to continue.',
            'password.confirmed' => 'The passwords you entered do not match.',
        ]);

        // Generate unique username (firstname + random digits)
        $base     = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', explode(' ', $validated['name'])[0]));
        $username = $base . rand(10, 9999);
        while (User::where('username', $username)->exists()) {
            $username = $base . rand(10, 9999);
        }

        // Generate unique referral code
        $referralCode = strtoupper(Str::random(8));
        while (User::where('referral_code', $referralCode)->exists()) {
            $referralCode = strtoupper(Str::random(8));
        }

        $user = User::create([
            'name'          => $validated['name'],
            'email'         => $validated['email'],
            'phone'         => $validated['phone'],
            'password'      => Hash::make($validated['password']),
            'username'      => $username,
            'user_type'     => 'normal',
            'is_active'     => true,
            'referral_code' => $referralCode,
            'referred_by'   => session('ref_code'), // optional referral tracking
        ]);

        // Auto-create wallet
        $user->wallet()->create([
            'balance'      => 0.00,
            'total_funded' => 0.00,
            'total_spent'  => 0.00,
        ]);

        event(new Registered($user));

        Auth::login($user);

        // Direct user immediately to PIN setup so they must set it before doing anything else
        return redirect()->route('pin.setup')
            ->with('success', 'Registration successful! Please set your 4-digit transaction PIN before doing anything else.');
    }

    // ─── Login OTP ────────────────────────────────────────────────────────────

    public function showLoginOtp(): View|RedirectResponse
    {
        $uid = session('login_otp_uid');
        if (!$uid || !User::find($uid)) {
            session()->forget(['login_otp_uid', 'login_otp_remember']);
            return redirect()->route('login');
        }

        $email = User::find($uid)->email;
        [$local, $domain] = explode('@', $email, 2);
        $maskedEmail = substr($local, 0, 2) . str_repeat('*', max(strlen($local) - 2, 3)) . '@' . $domain;

        return view('auth.verify-login-otp', ['maskedEmail' => $maskedEmail]);
    }

    public function verifyLoginOtp(Request $request): RedirectResponse
    {
        $request->validate([
            'otp' => ['required', 'string', 'digits:6'],
        ]);

        $uid = session('login_otp_uid');
        if (!$uid) {
            return redirect()->route('login')->with('error', 'Session expired. Please login again.');
        }

        $stored = Cache::get('login_otp_' . $uid);
        $attemptKey = 'login_otp_attempts_' . $uid;

        if (!$stored || !hash_equals((string) $stored, (string) $request->input('otp'))) {
            $attempts = ((int) Cache::get($attemptKey, 0)) + 1;
            if ($attempts >= 5) {
                Cache::forget('login_otp_' . $uid);
                Cache::forget($attemptKey);
                return back()->withErrors(['otp' => 'Too many incorrect OTP attempts. Please request a new OTP.']);
            }
            Cache::put($attemptKey, $attempts, now()->addMinutes(10));
            return back()->withErrors(['otp' => 'Invalid or expired OTP. Please try again.']);
        }

        $user = User::find($uid);
        if (!$user) {
            return redirect()->route('login');
        }

        Cache::forget('login_otp_' . $uid);
        Cache::forget($attemptKey);
        $remember = session('login_otp_remember', false);
        session()->forget(['login_otp_uid', 'login_otp_remember']);

        Auth::login($user, $remember);
        $request->session()->regenerate();

        UserLoginLog::record([
            'user_id'           => $user->id,
            'email_or_username' => $user->email,
            'channel'           => 'web',
            'status'            => 'success',
        ]);

        if ($user->isSuperAdmin() || $user->isAdmin()) {
            return redirect()->intended(route('admin.dashboard'));
        }

        return redirect()->intended(route('dashboard'));
    }

    public function resendLoginOtp(Request $request): RedirectResponse
    {
        $uid = session('login_otp_uid');
        if (!$uid) {
            return redirect()->route('login');
        }

        $rateLimitKey = 'login_otp_rate_' . $uid;
        if (Cache::has($rateLimitKey)) {
            return back()->with('error', 'Please wait 60 seconds before requesting another OTP.');
        }

        $user = User::find($uid);
        if (!$user) {
            return redirect()->route('login');
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put('login_otp_' . $uid, $otp, now()->addMinutes(10));
        Cache::forget('login_otp_attempts_' . $uid);
        Cache::put($rateLimitKey, true, 60);

        $this->sendLoginOtpEmail($user, $otp);

        return back()->with('success', 'A new OTP has been sent to your email address.');
    }

    private function sendLoginOtpEmail(User $user, string $otp): void
    {


        $siteName = AppSetting::get('site_name', config('app.name'));

        try {
            Mail::to($user->email)->send(new LoginOtpMail($user, $otp));
        } catch (\Exception $e) {
            Log::warning('[Login OTP] Failed to send email to ' . $user->email . ': ' . $e->getMessage());
        }

        Log::info('[Login OTP] Email dispatched', ['user_id' => $user->id]);
    }

    // ─── Logout ───────────────────────────────────────────────────────────────

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/');
    }

    // ─── Forgot Password ──────────────────────────────────────────────────────

    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);

        $status = Password::sendResetLink($request->only('email'));

        return $status === Password::ResetLinkSent
            ? back()->with('status', __($status))
            : back()->withErrors(['email' => __($status)]);
    }

    // ─── Reset Password ───────────────────────────────────────────────────────

    public function showResetPassword(Request $request, string $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->email,
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token'    => ['required'],
            'email'    => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill(['password' => Hash::make($password)])->save();
            }
        );

        return $status === Password::PasswordReset
            ? redirect()->route('login')->with('status', __($status))
            : back()->withErrors(['email' => [__($status)]]);
    }

    // ─── Google OAuth ─────────────────────────────────────────────────────────

    public function redirectToGoogle(Request $request)
    {
        if (AppSetting::get('google_auth_status', '1') === '0') {
            return redirect()->route('login')->with('error', 'Google authentication is currently disabled.');
        }

        if ($request->filled('ref')) {
            session(['ref_code' => strtoupper(trim($request->ref))]);
        } elseif ($request->filled('referral_code')) {
            session(['ref_code' => strtoupper(trim($request->referral_code))]);
        }

        $clientId = AppSetting::get('google_client_id') ?: config('services.google.client_id');
        $clientSecret = AppSetting::get('google_client_secret') ?: config('services.google.client_secret');
        $redirectUri = AppSetting::get('google_redirect_uri') ?: config('services.google.redirect');

        if (!$clientId || !$clientSecret) {
            return redirect()->route('login')->with('error', 'Google authentication is not fully configured.');
        }

        return Socialite::buildProvider(\Laravel\Socialite\Two\GoogleProvider::class, [
            'client_id'     => $clientId,
            'client_secret' => $clientSecret,
            'redirect'      => $redirectUri,
        ])->redirect();
    }

    public function handleGoogleCallback(Request $request)
    {
        if (AppSetting::get('google_auth_status', '1') === '0') {
            return redirect()->route('login')->with('error', 'Google authentication is currently disabled.');
        }

        try {
            $clientId = AppSetting::get('google_client_id') ?: config('services.google.client_id');
            $clientSecret = AppSetting::get('google_client_secret') ?: config('services.google.client_secret');
            $redirectUri = AppSetting::get('google_redirect_uri') ?: config('services.google.redirect');

            $socialiteUser = Socialite::buildProvider(\Laravel\Socialite\Two\GoogleProvider::class, [
                'client_id'     => $clientId,
                'client_secret' => $clientSecret,
                'redirect'      => $redirectUri,
            ])->user();
        } catch (\Exception $e) {
            Log::error('Google Auth Error: ' . $e->getMessage());
            return redirect()->route('login')->with('error', 'Google sign-in failed. Please try again or sign in with your email.');
        }

        $user = User::where('google_id', $socialiteUser->getId())
            ->orWhere('email', $socialiteUser->getEmail())
            ->first();

        if ($user) {
            $dirty = false;
            if (!$user->google_id) {
                $user->google_id = $socialiteUser->getId();
                $dirty = true;
            }
            if (empty($user->referral_code)) {
                do {
                    $refCode = strtoupper(Str::random(8));
                } while (User::where('referral_code', $refCode)->exists());
                $user->referral_code = $refCode;
                $dirty = true;
            }
            if (empty($user->avatar) && $socialiteUser->getAvatar()) {
                $user->avatar = $socialiteUser->getAvatar();
                $dirty = true;
            }
            if ($dirty) {
                $user->save();
            }
        } else {
            $baseUsername = Str::slug(explode('@', $socialiteUser->getEmail())[0], '');
            $username = $baseUsername;
            while (User::where('username', $username)->exists()) {
                $username = $baseUsername . rand(100, 999);
            }

            do {
                $referralCode = strtoupper(Str::random(8));
            } while (User::where('referral_code', $referralCode)->exists());

            $referrerCode = session('ref_code');
            if ($referrerCode) {
                $validReferrer = User::where('referral_code', $referrerCode)->first();
                if (!$validReferrer) {
                    $referrerCode = null;
                }
            }

            $user = User::create([
                'name'              => $socialiteUser->getName() ?? $socialiteUser->getNickname() ?? 'Google User',
                'username'          => $username,
                'email'             => $socialiteUser->getEmail(),
                'google_id'         => $socialiteUser->getId(),
                'avatar'            => $socialiteUser->getAvatar(),
                'email_verified_at' => now(),
                'is_active'         => true,
                'user_type'         => 'normal',
                'referral_code'     => $referralCode,
                'referred_by'       => $referrerCode,
            ]);

            $user->wallet()->create([
                'balance'      => 0.00,
                'total_funded' => 0.00,
                'total_spent'  => 0.00,
            ]);

            event(new Registered($user));
            session()->forget('ref_code');
        }

        Auth::login($user, true);

        UserLoginLog::record([
            'email_or_username' => $user->email,
            'channel'           => 'web_google',
            'status'            => 'success',
        ]);

        if (empty($user->phone)) {
            return redirect()->route('profile.complete')
                ->with('info', 'Please complete your profile by entering your phone number and setting up your transaction PIN.');
        }

        if (empty($user->transaction_pin)) {
            return redirect()->route('pin.setup')->with('warning', 'Welcome! Please set up your 4-digit transaction PIN to secure your account.');
        }

        if ($user->isSuperAdmin() || $user->isAdmin()) {
            return redirect()->intended(route('admin.dashboard'));
        }

        return redirect()->intended(route('dashboard'));
    }
}
