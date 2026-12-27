<?php

namespace App\Http\Middleware;

use App\Models\AppSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ($user->is_active === false || $user->trashed())) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Your account has been deactivated.',
                ], 403);
            }
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect()->route('login')->with('error', 'Your account is deactivated.');
        }

        // If admin has disabled email verification, pass through
        if (AppSetting::get('email_verification', '1') !== '1') {
            return $next($request);
        }

        if ($user && !$user->hasVerifiedEmail()) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'status'                      => false,
                    'message'                     => 'Your email address is not verified.',
                    'requires_email_verification' => true,
                ], 403);
            }
            return redirect()->route('verification.notice');
        }

        // If phone/OTP verification is enabled, enforce it
        if (AppSetting::get('otp_verification', '0') === '1') {
            if ($user && empty($user->phone)) {
                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json([
                        'status'                      => false,
                        'message'                     => 'Profile completion required: phone number is missing.',
                        'requires_profile_completion' => true,
                    ], 403);
                }
                return redirect()->route('profile.complete')
                    ->with('info', 'Please complete your profile by entering your phone number.');
            }

            if ($user && !$user->hasVerifiedPhone()) {
                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json([
                        'status'                      => false,
                        'message'                     => 'Your phone number is not verified.',
                        'requires_phone_verification' => true,
                    ], 403);
                }
                return redirect()->route('verification.phone')
                    ->with('info', 'Please verify your phone number to continue.');
            }
        }

        return $next($request);
    }
}
