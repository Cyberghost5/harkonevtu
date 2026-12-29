<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PinController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\WalletFundingController;
use App\Http\Controllers\AirtimeController;
use App\Http\Controllers\DataController;
use App\Http\Controllers\ElectricityController;
use App\Http\Controllers\CableController;
use App\Http\Controllers\ExamPinController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AdminTransactionController;
use App\Http\Controllers\Admin\AdminFundingController;
use App\Http\Controllers\Admin\AdminApiLogController;
use App\Http\Controllers\Admin\AdminSettingsController;
use App\Http\Controllers\Admin\AdminCouponController;
use App\Http\Controllers\Admin\AdminSearchController;
use App\Http\Controllers\Admin\AdminReportController;
use App\Http\Controllers\Admin\AdminRoleController;
use App\Http\Controllers\Admin\AdminAdministratorController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\UserSettingsController;
use App\Http\Controllers\LockScreenController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $layout = \App\Models\AppSetting::get('landing_page_layout', 'vtu_default');
    if ($layout === 'company_profile') {
        return view('company-profile');
    }
    return view('index');
})->name('home');

Route::view('/company-profile', 'company-profile')->name('company-profile');
Route::view('/vtu-home', 'index')->name('vtu-home');

Route::get('/docs', [\App\Http\Controllers\ApiDocController::class, 'index']);
Route::get('/api/docs', [\App\Http\Controllers\ApiDocController::class, 'index'])->name('api.docs');
Route::get('/api/docs/postman', [\App\Http\Controllers\ApiDocController::class, 'exportPostman'])->name('api.docs.postman');

Route::post('/contact/send', [SupportController::class, 'send'])->name('contact.send');

Route::view('/download', 'download')->name('app.download');
Route::view('/privacy-policy', 'privacy')->name('privacy-policy');
Route::view('/terms-and-conditions', 'terms-conditions')->name('terms-conditions');
Route::view('/terms-of-service', 'terms-of-service')->name('terms-of-service');

// ── Guest-only routes ─────────────────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login',          [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login',         [AuthController::class, 'login'])->middleware('throttle:auth-strict');

    Route::get('/register',       [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register',      [AuthController::class, 'register'])->middleware('throttle:auth-strict');

    Route::get('/forgot-password',  [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:auth-strict')->name('password.email');

    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password',        [AuthController::class, 'resetPassword'])->middleware('throttle:auth-strict')->name('password.update');

    // Google OAuth Routes
    Route::get('/auth/google/redirect', [AuthController::class, 'redirectToGoogle'])->name('auth.google.redirect');
    Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');
});

// ── Login OTP (pre-auth state - no guest or auth middleware) ──────────────────
Route::get('/login/verify-otp',  [AuthController::class, 'showLoginOtp'])->name('login.otp');
Route::post('/login/verify-otp', [AuthController::class, 'verifyLoginOtp'])->middleware('throttle:auth-strict')->name('login.otp.verify');
Route::post('/login/resend-otp', [AuthController::class, 'resendLoginOtp'])->middleware('throttle:auth-strict')->name('login.otp.resend');

// ── Auth-only (no verification / PIN required - verification + PIN setup flow) ─
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Email verification
    Route::get('/verify-email', [VerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'verifyEmail'])
        ->middleware('signed')->name('verification.verify');
    Route::post('/email/resend', [VerificationController::class, 'resendEmail'])
        ->middleware('throttle:6,1')->name('verification.send');

    // Phone verification
    Route::get('/verify-phone',          [VerificationController::class, 'showPhoneVerification'])->name('verification.phone');
    Route::post('/verify-phone/send',    [VerificationController::class, 'sendPhoneOtp'])->name('verification.phone.send');
    Route::post('/verify-phone/confirm', [VerificationController::class, 'verifyPhone'])->name('verification.phone.confirm');

    // Profile Completion (for Google signups or users missing phone / PIN)
    Route::get('/complete-profile',  [\App\Http\Controllers\Auth\ProfileCompletionController::class, 'show'])->name('profile.complete');
    Route::post('/complete-profile', [\App\Http\Controllers\Auth\ProfileCompletionController::class, 'store'])->name('profile.complete.store');

    // PIN setup (middleware ensures not-yet-set users are here)
    Route::get('/setup-pin',  [PinController::class, 'showSetup'])->name('pin.setup');
    Route::post('/setup-pin', [PinController::class, 'storePin'])->name('pin.store');
});

// ── Protected routes (auth + verified + PIN set) ──────────────────────────────
Route::middleware(['auth', 'ensure.verified', 'ensure.pin', 'ensure.not_locked'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // KYC Verification
    Route::get('/kyc',       [\App\Http\Controllers\KycController::class, 'index'])->name('kyc.index');
    Route::post('/kyc',      [\App\Http\Controllers\KycController::class, 'submit'])->middleware('throttle:pin-verify')->name('kyc.submit');

    // Stop Impersonation
    Route::post('/impersonate/stop', [\App\Http\Controllers\Admin\AdminUserController::class, 'stopImpersonate'])->name('users.impersonate.stop');

    // PIN confirmation AJAX
    Route::post('/pin/verify', [PinController::class, 'verify'])->middleware('throttle:pin-verify')->name('pin.verify');

    // ── Wallet Funding ────────────────────────────────────────────────────────
    Route::prefix('wallet/fund')->name('wallet.fund.')->group(function () {
        // Pages
        Route::get('/gateway', [WalletFundingController::class, 'gateway'])->name('gateway');
        Route::get('/auto',    [WalletFundingController::class, 'autoBankTransfer'])->name('auto');
        Route::get('/manual',  [WalletFundingController::class, 'manual'])->name('manual');
        Route::get('/coupon',  [WalletFundingController::class, 'coupon'])->name('coupon');

        // Gateway: initiate + verify
        Route::post('/gateway/initiate',           [WalletFundingController::class, 'initiateGateway'])->middleware('throttle:purchase')->name('gateway.initiate');
        Route::post('/gateway/verify/paystack',    [WalletFundingController::class, 'verifyPaystack'])->name('gateway.verify.paystack');
        Route::post('/gateway/verify/flutterwave', [WalletFundingController::class, 'verifyFlutterwave'])->name('gateway.verify.flutterwave');
        Route::post('/gateway/verify/monnify',     [WalletFundingController::class, 'verifyMonnify'])->name('gateway.verify.monnify');
        Route::match(['get', 'post'], '/gateway/verify/payscribe', [WalletFundingController::class, 'verifyPayscribe'])->name('gateway.verify.payscribe');
        Route::match(['get', 'post'], '/gateway/ve', [WalletFundingController::class, 'verifyPayscribe']);
        Route::get('/gateway/flutterwave/callback',[WalletFundingController::class, 'flutterwaveRedirectCallback'])->name('gateway.flutterwave.callback');
    });

    // Short PayScribe callback route (under 50 chars for PayScribe link redirect limits)
    Route::match(['get', 'post'], '/ps/cb', [WalletFundingController::class, 'verifyPayscribe'])->name('payscribe.callback');
    // Alias for PayScribe links that were truncated at 50 chars (/wallet/fund/gateway/ve)
    Route::match(['get', 'post'], '/wallet/fund/gateway/ve', [WalletFundingController::class, 'verifyPayscribe']);

    Route::prefix('wallet/fund')->name('wallet.fund.')->group(function () {

        // Manual proof of payment
        Route::post('/manual/submit', [WalletFundingController::class, 'submitManual'])->name('manual.submit');

        // Auto bank transfer (DVA)
        Route::post('/auto/generate', [WalletFundingController::class, 'generateVirtualAccount'])->middleware('throttle:pin-verify')->name('auto.generate');

        // Coupon redemption
        Route::post('/coupon/redeem', [WalletFundingController::class, 'redeemCoupon'])->middleware('throttle:purchase')->name('coupon.redeem');
    });

    // ── Services ──────────────────────────────────────────────────────────────
    Route::prefix('services')->name('services.')->group(function () {
        Route::get('/airtime',           [AirtimeController::class, 'index'])->name('airtime');
        Route::post('/airtime/purchase', [AirtimeController::class, 'purchase'])->middleware('throttle:purchase')->name('airtime.purchase');

        Route::get('/data',              [DataController::class, 'index'])->name('data');
        Route::post('/data/plans',       [DataController::class, 'getPlans'])->name('data.plans');
        Route::post('/data/purchase',    [DataController::class, 'purchase'])->middleware('throttle:purchase')->name('data.purchase');

        Route::get('/electricity',                 [ElectricityController::class, 'index'])->name('electricity');
        Route::post('/electricity/validate-meter', [ElectricityController::class, 'validateMeter'])->name('electricity.validate');
        Route::post('/electricity/purchase',       [ElectricityController::class, 'purchase'])->middleware('throttle:purchase')->name('electricity.purchase');

        Route::get('/cable',                   [CableController::class, 'index'])->name('cable');
        Route::post('/cable/plans',            [CableController::class, 'getPlans'])->name('cable.plans');
        Route::post('/cable/validate-card',    [CableController::class, 'validateCard'])->name('cable.validate');
        Route::post('/cable/purchase',         [CableController::class, 'purchase'])->middleware('throttle:purchase')->name('cable.purchase');

        Route::get('/epins',              [ExamPinController::class, 'index'])->name('epins');
        Route::post('/epins/purchase',    [ExamPinController::class, 'purchase'])->middleware('throttle:purchase')->name('epins.purchase');
        Route::match(['get', 'post'], '/epins/download-pdf', [ExamPinController::class, 'downloadPdf'])->name('epins.download-pdf');

        Route::get('/airtime-to-cash',         [\App\Http\Controllers\AirtimeToCashController::class, 'index'])->name('airtime-to-cash');
        Route::post('/airtime-to-cash/submit', [\App\Http\Controllers\AirtimeToCashController::class, 'submit'])->middleware('throttle:purchase')->name('airtime-to-cash.submit');

        Route::get('/print-pins',            [\App\Http\Controllers\VoucherPrintingController::class, 'index'])->name('print-pins');
        Route::post('/print-pins/generate',  [\App\Http\Controllers\VoucherPrintingController::class, 'generate'])->middleware('throttle:purchase')->name('print-pins.generate');
        Route::get('/print-pins/print',      [\App\Http\Controllers\VoucherPrintingController::class, 'printVouchers'])->name('print-pins.print');
        Route::match(['get', 'post'], '/print-pins/download-pdf', [\App\Http\Controllers\VoucherPrintingController::class, 'downloadPdf'])->name('print-pins.download-pdf');

        Route::get('/betting',            [\App\Http\Controllers\BettingController::class, 'index'])->name('betting');
        Route::post('/betting/validate',  [\App\Http\Controllers\BettingController::class, 'validateCustomer'])->name('betting.validate');
        Route::post('/betting/purchase',  [\App\Http\Controllers\BettingController::class, 'purchase'])->middleware('throttle:purchase')->name('betting.purchase');

        Route::get('/bulksms',           [\App\Http\Controllers\BulkSmsController::class, 'index'])->name('bulksms');
        Route::post('/bulksms/preview',  [\App\Http\Controllers\BulkSmsController::class, 'preview'])->name('bulksms.preview');
        Route::post('/bulksms/send',     [\App\Http\Controllers\BulkSmsController::class, 'send'])->middleware('throttle:purchase')->name('bulksms.send');
    });

    // ── Referral ──────────────────────────────────────────────────────────────
    Route::get('/referral',           [ReferralController::class, 'index'])->name('referral');
    Route::post('/referral/withdraw', [ReferralController::class, 'withdraw'])->middleware('throttle:purchase')->name('referral.withdraw');

    // ── Pricing ───────────────────────────────────────────────────────────────
    Route::get('/pricing', [PricingController::class, 'index'])->name('pricing');

    // ── Transaction History ───────────────────────────────────────────────────
    Route::get('/transactions',               [TransactionController::class, 'index'])->name('transactions');
    Route::get('/transactions/{type}/{id}',   [TransactionController::class, 'show'])
        ->whereIn('type', ['service', 'wallet'])
        ->whereNumber('id')
        ->name('transactions.show');

    // ── Contact Support ──────────────────────────────────────────────────────
    Route::get('/support', [SupportController::class, 'index'])->name('support');

    // ── User Settings ──────────────────────────────────────────────────────
    Route::get('/settings',                         [UserSettingsController::class, 'index'])->name('settings');
    Route::put('/settings/profile',                 [UserSettingsController::class, 'updateProfile'])->name('settings.profile.update');
    Route::match(['post', 'put'], '/settings/notification', [UserSettingsController::class, 'updateNotification'])->name('settings.notification');
    Route::post('/settings/upgrade-agent',          [UserSettingsController::class, 'upgradeToAgent'])->name('settings.upgrade-agent');
    Route::put('/settings/password',                [UserSettingsController::class, 'changePassword'])->name('settings.password.change');
    Route::put('/settings/pin/change',              [UserSettingsController::class, 'changePin'])->name('settings.pin.change');
    Route::post('/settings/pin/reset-request',      [UserSettingsController::class, 'requestPinReset'])->name('settings.pin.reset.request');
    Route::put('/settings/bank',                    [UserSettingsController::class, 'updateBankDetails'])->name('settings.bank.update');
    Route::post('/settings/api/generate',           [UserSettingsController::class, 'generateApiToken'])->name('settings.api.generate');
    Route::delete('/settings/delete',               [UserSettingsController::class, 'deleteAccount'])->name('settings.delete');

    // Biometrics Setup
    Route::post('/settings/biometrics/register/options', [UserSettingsController::class, 'biometricRegisterOptions'])->name('settings.biometrics.register.options');
    Route::post('/settings/biometrics/register/verify',  [UserSettingsController::class, 'biometricRegisterVerify'])->name('settings.biometrics.register.verify');
    Route::delete('/settings/biometrics/{id}',           [UserSettingsController::class, 'biometricDelete'])->name('settings.biometrics.delete');
});

// ── PIN Reset (no auth needed - accessed via email link) ──────────────────────
Route::get('/settings/pin/reset/{token}',  [UserSettingsController::class, 'showPinReset'])->name('settings.pin.reset.form');
Route::post('/settings/pin/reset/{token}', [UserSettingsController::class, 'resetPin'])->name('settings.pin.reset.submit');

// ── Lock Screen Routes ────────────────────────────────────────────────────────
Route::middleware(['auth'])->group(function () {
    Route::get('/lockscreen',                       [LockScreenController::class, 'show'])->name('lockscreen');
    Route::post('/lockscreen/unlock-password',      [LockScreenController::class, 'unlockPassword'])->name('lockscreen.unlock');
    Route::post('/lockscreen/fingerprint/options',  [LockScreenController::class, 'fingerprintOptions'])->name('lockscreen.biometric.options');
    Route::post('/lockscreen/fingerprint/verify',   [LockScreenController::class, 'fingerprintVerify'])->name('lockscreen.biometric.verify');
});

// ── Payment & Provider Webhooks (no auth, no CSRF) ─────────────────────────
Route::withoutMiddleware(['web'])->middleware('throttle:webhooks')->group(function () {
    Route::post('/webhook/paystack',    [WalletFundingController::class, 'paystackWebhook'])->name('webhook.paystack');
    Route::post('/webhook/flutterwave', [WalletFundingController::class, 'flutterwaveWebhook'])->name('webhook.flutterwave');
    Route::post('/webhook/monnify',     [WalletFundingController::class, 'monnifyWebhook'])->name('webhook.monnify');
    Route::post('/webhook/payscribe',   [WalletFundingController::class, 'payscribeWebhook'])->name('webhook.payscribe');
    Route::post('/webhook/vtpass',      [WalletFundingController::class, 'vtpassWebhook'])->name('webhook.vtpass');
    Route::post('/webhook/smeplug',     [WalletFundingController::class, 'smeplugWebhook'])->name('webhook.smeplug');
});

// ── Admin Panel ───────────────────────────────────────────────────────────────
Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin', 'ensure.not_locked'])->group(function () {
    Route::get('/',                    [AdminDashboardController::class, 'index'])->name('dashboard');

    // Search
    Route::get('/search',              [AdminSearchController::class, 'index'])->name('search');
    Route::get('/search/live',         [AdminSearchController::class, 'live'])->name('search.live');

    // Users
    Route::get('/users',                       [AdminUserController::class, 'index'])->name('users.index')->middleware('permission:users.read');
    Route::get('/users/create',                [AdminUserController::class, 'create'])->name('users.create')->middleware('permission:users.create');
    Route::post('/users',                      [AdminUserController::class, 'store'])->name('users.store')->middleware('permission:users.create');
    Route::get('/users/{user}',                [AdminUserController::class, 'show'])->name('users.show')->middleware('permission:users.read');
    Route::get('/users/{user}/edit',           [AdminUserController::class, 'edit'])->name('users.edit')->middleware('permission:users.update');
    Route::patch('/users/{user}',              [AdminUserController::class, 'update'])->name('users.update')->middleware('permission:users.update');
    Route::delete('/users/{user}',             [AdminUserController::class, 'destroy'])->name('users.destroy')->middleware('permission:users.delete');
    Route::post('/users/{user}/adjust-wallet',   [AdminUserController::class, 'adjustWallet'])->name('users.adjust-wallet')->middleware('permission:users.wallet_adjust');
    Route::post('/users/{user}/impersonate',     [AdminUserController::class, 'impersonate'])->name('users.impersonate')->middleware('permission:users.impersonate');
    Route::post('/users/{user}/revoke-sessions', [AdminUserController::class, 'revokeSessions'])->name('users.revoke-sessions')->middleware('permission:users.update');
    Route::post('/users/{user}/generate-dva',                     [AdminUserController::class, 'generateDva'])->name('users.generate-dva')->middleware('permission:users.update');
    Route::post('/users/{user}/assign-dva',                       [AdminUserController::class, 'assignVirtualAccount'])->name('users.assign-dva')->middleware('permission:users.update');
    Route::delete('/users/{user}/virtual-accounts/{virtualAccount}', [AdminUserController::class, 'destroyVirtualAccount'])->name('users.virtual-accounts.destroy')->middleware('permission:users.update');

    // Administrators Management
    Route::get('/admins',                [AdminAdministratorController::class, 'index'])->name('admins.index')->middleware('permission:admins.read');
    Route::get('/admins/create',         [AdminAdministratorController::class, 'create'])->name('admins.create')->middleware('permission:admins.create');
    Route::post('/admins',               [AdminAdministratorController::class, 'store'])->name('admins.store')->middleware('permission:admins.create');
    Route::get('/admins/{user}/edit',    [AdminAdministratorController::class, 'edit'])->name('admins.edit')->middleware('permission:admins.update');
    Route::patch('/admins/{user}',       [AdminAdministratorController::class, 'update'])->name('admins.update')->middleware('permission:admins.update');
    Route::post('/admins/{user}/demote', [AdminAdministratorController::class, 'demote'])->name('admins.demote')->middleware('permission:admins.delete');

    // Roles & Permissions Management (RBAC)
    Route::get('/roles',                 [AdminRoleController::class, 'index'])->name('roles.index')->middleware('permission:roles.read');
    Route::get('/roles/create',          [AdminRoleController::class, 'create'])->name('roles.create')->middleware('permission:roles.create');
    Route::post('/roles',                [AdminRoleController::class, 'store'])->name('roles.store')->middleware('permission:roles.create');
    Route::get('/roles/{role}/edit',     [AdminRoleController::class, 'edit'])->name('roles.edit')->middleware('permission:roles.update');
    Route::patch('/roles/{role}',        [AdminRoleController::class, 'update'])->name('roles.update')->middleware('permission:roles.update');
    Route::delete('/roles/{role}',       [AdminRoleController::class, 'destroy'])->name('roles.destroy')->middleware('permission:roles.delete');

    // Transactions
    Route::get('/transactions',                 [AdminTransactionController::class, 'index'])->name('transactions.index')->middleware('permission:transactions.read');
    Route::get('/transactions/ref/{reference}', [AdminTransactionController::class, 'viewByReference'])->name('transactions.by-reference')->middleware('permission:transactions.read');
    Route::get('/transactions/{type}/{id}',     [AdminTransactionController::class, 'show'])->name('transactions.show')->middleware('permission:transactions.read');

    // Reports & Analytics
    Route::get('/reports',                       [AdminReportController::class, 'index'])->name('reports.index')->middleware('permission:reports.read');
    Route::get('/reports/pdf',                   [AdminReportController::class, 'exportPdf'])->name('reports.pdf')->middleware('permission:reports.export');
    Route::get('/reports/print',                 [AdminReportController::class, 'printView'])->name('reports.print')->middleware('permission:reports.export');
    Route::post('/reports/send-email',           [AdminReportController::class, 'sendEmailReport'])->name('reports.send-email')->middleware('permission:reports.read');
    Route::post('/reports/settings',             [AdminReportController::class, 'updateSchedule'])->name('reports.settings')->middleware('permission:settings.update');

    // Funding Requests
    Route::get('/funding',             [AdminFundingController::class, 'index'])->name('funding.index')->middleware('permission:funding.read');
    Route::post('/funding/{id}/approve', [AdminFundingController::class, 'approve'])->name('funding.approve')->middleware('permission:funding.update');
    Route::post('/funding/{id}/reject',  [AdminFundingController::class, 'reject'])->name('funding.reject')->middleware('permission:funding.update');

    // Airtime to Cash Requests
    Route::get('/airtime-to-cash',             [\App\Http\Controllers\Admin\AdminAirtimeToCashController::class, 'index'])->name('airtime-to-cash.index')->middleware('permission:airtime_to_cash.read');
    Route::post('/airtime-to-cash/{id}/approve', [\App\Http\Controllers\Admin\AdminAirtimeToCashController::class, 'approve'])->name('airtime-to-cash.approve')->middleware('permission:airtime_to_cash.update');
    Route::post('/airtime-to-cash/{id}/reject',  [\App\Http\Controllers\Admin\AdminAirtimeToCashController::class, 'reject'])->name('airtime-to-cash.reject')->middleware('permission:airtime_to_cash.update');

    // API Logs & User Logs
    Route::get('/api-logs',            [AdminApiLogController::class, 'index'])->name('api-logs.index')->middleware('permission:api_logs.read');
    Route::get('/user-logs',           [\App\Http\Controllers\Admin\AdminUserLogController::class, 'index'])->name('user-logs.index')->middleware('permission:users.read');

    // Push Notifications
    Route::get('/notifications',            [\App\Http\Controllers\Admin\AdminNotificationController::class, 'index'])->name('notifications.index')->middleware('permission:settings.update');
    Route::post('/notifications/send',      [\App\Http\Controllers\Admin\AdminNotificationController::class, 'send'])->name('notifications.send')->middleware('permission:settings.update');
    Route::post('/notifications/{id}/resend',[\App\Http\Controllers\Admin\AdminNotificationController::class, 'resend'])->name('notifications.resend')->middleware('permission:settings.update');

    // Email Notifications
    Route::get('/notifications/email',       [\App\Http\Controllers\Admin\AdminNotificationController::class, 'emailIndex'])->name('notifications.email.index')->middleware('permission:settings.update');
    Route::post('/notifications/email/send', [\App\Http\Controllers\Admin\AdminNotificationController::class, 'emailSend'])->name('notifications.email.send')->middleware('permission:settings.update');

    // Settings - redirect legacy index to general
    Route::get('/settings',                        fn() => redirect()->route('admin.settings.general'))->name('settings.index');

    // General Settings
    Route::get('/settings/general',                [AdminSettingsController::class, 'general'])->name('settings.general')->middleware('permission:settings.read');
    Route::post('/settings/general',               [AdminSettingsController::class, 'updateGeneral'])->name('settings.general.update')->middleware('permission:settings.update');

    // Email Settings
    Route::get('/settings/email',                  [AdminSettingsController::class, 'email'])->name('settings.email')->middleware('permission:settings.read');
    Route::post('/settings/email',                 [AdminSettingsController::class, 'updateEmail'])->name('settings.email.update')->middleware('permission:settings.update');
    Route::post('/settings/email/test',            [AdminSettingsController::class, 'sendTestEmail'])->name('settings.email.test')->middleware('permission:settings.update');

    // API Keys Settings
    Route::get('/settings/api-keys',               [AdminSettingsController::class, 'apiKeys'])->name('settings.api-keys')->middleware('permission:settings.api_keys');
    Route::post('/settings/api-keys',              [AdminSettingsController::class, 'updateApiKeys'])->name('settings.api-keys.update')->middleware('permission:settings.api_keys');

    // API Settings
    Route::get('/settings/api',                    [AdminSettingsController::class, 'api'])->name('settings.api')->middleware('permission:settings.read');
    Route::post('/settings/api',                   [AdminSettingsController::class, 'updateApi'])->name('settings.api.update')->middleware('permission:settings.update');

    // Account Settings (bank accounts CRUD)
    Route::get('/settings/accounts',               [AdminSettingsController::class, 'accounts'])->name('settings.accounts')->middleware('permission:settings.read');
    Route::post('/settings/accounts',              [AdminSettingsController::class, 'storeAccount'])->name('settings.accounts.store')->middleware('permission:settings.update');
    Route::patch('/settings/accounts/{id}',        [AdminSettingsController::class, 'updateAccount'])->name('settings.accounts.update')->middleware('permission:settings.update');
    Route::delete('/settings/accounts/{id}',       [AdminSettingsController::class, 'destroyAccount'])->name('settings.accounts.destroy')->middleware('permission:settings.update');

    // Cable Plan Settings
    Route::get('/settings/cable-plans',            [AdminSettingsController::class, 'cablePlans'])->name('settings.cable-plans')->middleware('permission:settings.read');
    Route::post('/settings/cable-plans',           [AdminSettingsController::class, 'storeCablePlan'])->name('settings.cable-plans.store')->middleware('permission:settings.update');
    Route::patch('/settings/cable-plans/{id}',     [AdminSettingsController::class, 'updateCablePlan'])->name('settings.cable-plans.update')->middleware('permission:settings.update');
    Route::delete('/settings/cable-plans/{id}',    [AdminSettingsController::class, 'destroyCablePlan'])->name('settings.cable-plans.destroy')->middleware('permission:settings.update');

    // Data Plan Settings
    Route::get('/settings/data-plans/{network?}',  [AdminSettingsController::class, 'dataPlans'])->name('settings.data-plans')->middleware('permission:settings.read');
    Route::post('/settings/data-plans',            [AdminSettingsController::class, 'storeDataPlan'])->name('settings.data-plans.store')->middleware('permission:settings.update');
    Route::patch('/settings/data-plans/{id}',      [AdminSettingsController::class, 'updateDataPlan'])->name('settings.data-plans.update')->middleware('permission:settings.update');
    Route::delete('/settings/data-plans/{id}',     [AdminSettingsController::class, 'destroyDataPlan'])->name('settings.data-plans.destroy')->middleware('permission:settings.update');

    // Exam Pin Settings
    Route::get('/settings/exam-pins',              [AdminSettingsController::class, 'examPins'])->name('settings.exam-pins')->middleware('permission:settings.read');
    Route::post('/settings/exam-pins',             [AdminSettingsController::class, 'storeExamPin'])->name('settings.exam-pins.store')->middleware('permission:settings.update');
    Route::patch('/settings/exam-pins/{id}',       [AdminSettingsController::class, 'updateExamPin'])->name('settings.exam-pins.update')->middleware('permission:settings.update');
    Route::delete('/settings/exam-pins/{id}',      [AdminSettingsController::class, 'destroyExamPin'])->name('settings.exam-pins.destroy')->middleware('permission:settings.update');

    // Onboarding Slides Settings
    Route::get('/settings/onboarding',             [AdminSettingsController::class, 'onboardingSlides'])->name('settings.onboarding')->middleware('permission:settings.read');
    Route::post('/settings/onboarding',            [AdminSettingsController::class, 'storeOnboardingSlide'])->name('settings.onboarding.store')->middleware('permission:settings.update');
    Route::patch('/settings/onboarding/{id}',      [AdminSettingsController::class, 'updateOnboardingSlide'])->name('settings.onboarding.update')->middleware('permission:settings.update');
    Route::delete('/settings/onboarding/{id}',     [AdminSettingsController::class, 'destroyOnboardingSlide'])->name('settings.onboarding.destroy')->middleware('permission:settings.update');

    // Coupons
    Route::get('/coupons',             [AdminCouponController::class, 'index'])->name('coupons.index')->middleware('permission:coupons.read');
    Route::post('/coupons',            [AdminCouponController::class, 'store'])->name('coupons.store')->middleware('permission:coupons.create');
    Route::patch('/coupons/{coupon}',  [AdminCouponController::class, 'update'])->name('coupons.update')->middleware('permission:coupons.update');
    Route::delete('/coupons/{coupon}', [AdminCouponController::class, 'destroy'])->name('coupons.destroy')->middleware('permission:coupons.delete');

    // Server Monitoring & Gemini AI (Super Admin only)
    Route::middleware('super_admin')->group(function () {
        Route::get('/monitoring',                          [\App\Http\Controllers\Admin\AdminMonitoringController::class, 'index'])->name('monitoring');
        Route::get('/monitoring/data',                     [\App\Http\Controllers\Admin\AdminMonitoringController::class, 'data'])->name('monitoring.data');

        Route::get('/gemini',                              [\App\Http\Controllers\Admin\AdminGeminiController::class, 'index'])->name('gemini');
        Route::get('/gemini/conversations',                [\App\Http\Controllers\Admin\AdminGeminiController::class, 'conversations'])->name('gemini.conversations');
        Route::get('/gemini/conversations/{conversation}', [\App\Http\Controllers\Admin\AdminGeminiController::class, 'show'])->name('gemini.show');
        Route::post('/gemini/ask',                         [\App\Http\Controllers\Admin\AdminGeminiController::class, 'ask'])->name('gemini.ask');
        Route::patch('/gemini/conversations/{conversation}',[\App\Http\Controllers\Admin\AdminGeminiController::class, 'rename'])->name('gemini.rename');
        Route::delete('/gemini/conversations/{conversation}',[\App\Http\Controllers\Admin\AdminGeminiController::class, 'destroy'])->name('gemini.destroy');
    });
});


