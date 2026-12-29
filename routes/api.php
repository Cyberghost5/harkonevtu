<?php

use App\Http\Controllers\Api\v1\Auth\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - Version 1
|--------------------------------------------------------------------------
*/

Route::get('/docs', [\App\Http\Controllers\ApiDocController::class, 'index']);

// Provider Webhook fallback on api prefix (/api/webhook/smeplug)
Route::post('/webhook/smeplug', [\App\Http\Controllers\WalletFundingController::class, 'smeplugWebhook'])->middleware('throttle:webhooks');

Route::prefix('v1')->group(function () {

    // ── Authentication Endpoints (Milestone 1) ───────────────────────────────
    Route::prefix('auth')->group(function () {
        // Guest Auth Routes (rate-limited)
        Route::middleware('throttle:auth-strict')->group(function () {
            Route::post('/register',         [AuthController::class, 'register']);
            Route::post('/login',            [AuthController::class, 'login']);
            Route::post('/verify-otp',       [AuthController::class, 'verifyOtp']);
            Route::post('/resend-otp',       [AuthController::class, 'resendOtp']);
            Route::post('/verify-email-otp', [AuthController::class, 'verifyEmailOtp']);
            Route::post('/resend-email-otp', [AuthController::class, 'resendEmailOtp']);
            Route::post('/forgot-password',  [AuthController::class, 'forgotPassword']);
            Route::post('/reset-password',   [AuthController::class, 'resetPassword']);
            Route::post('/google',           [AuthController::class, 'googleAuth']);
        });

        // Authenticated Auth Routes (Sanctum Bearer Token Required)
        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/me',     [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::post('/complete-profile', [AuthController::class, 'completeProfile']);
        });
    });

    // ── User Profile & Account Management Endpoints (Milestone 2) ────────────
    Route::prefix('user')->middleware(['auth:sanctum', \App\Http\Middleware\EnsureVerified::class])->group(function () {
        Route::get('/profile',            [\App\Http\Controllers\Api\v1\User\UserController::class, 'profile']);
        Route::put('/profile',            [\App\Http\Controllers\Api\v1\User\UserController::class, 'updateProfile']);
        Route::post('/profile',           [\App\Http\Controllers\Api\v1\User\UserController::class, 'updateProfile']);
        Route::put('/password',           [\App\Http\Controllers\Api\v1\User\UserController::class, 'updatePassword']);
        Route::post('/unlock',            [\App\Http\Controllers\Api\v1\User\UserController::class, 'unlock']);
        Route::put('/pin',                [\App\Http\Controllers\Api\v1\User\UserController::class, 'updatePin'])->middleware('throttle:pin-verify');
        Route::post('/pin/verify',        [\App\Http\Controllers\Api\v1\User\UserController::class, 'verifyPin'])->middleware('throttle:pin-verify');
        Route::post('/pin/reset-request', [\App\Http\Controllers\Api\v1\User\UserController::class, 'requestPinReset'])->middleware('throttle:pin-verify');
        Route::put('/bank',               [\App\Http\Controllers\Api\v1\User\UserController::class, 'updateBank']);
        Route::post('/upgrade-agent',     [\App\Http\Controllers\Api\v1\User\UserController::class, 'upgradeAgent']);
        Route::post('/dva/generate',      [\App\Http\Controllers\Api\v1\User\UserController::class, 'generateDva'])->middleware('throttle:pin-verify');
        Route::delete('/account',         [\App\Http\Controllers\Api\v1\User\UserController::class, 'deleteAccount']);
        Route::post('/account/delete',    [\App\Http\Controllers\Api\v1\User\UserController::class, 'deleteAccount']);
        Route::post('/device-token',      [\App\Http\Controllers\Api\v1\User\DeviceTokenController::class, 'updateDeviceToken']);
        Route::delete('/device-token',    [\App\Http\Controllers\Api\v1\User\DeviceTokenController::class, 'removeDeviceToken']);
    });

    // ── Airtime Services Endpoints (Milestone 3) ──────────────────────────────
    Route::prefix('airtime')->middleware(['auth:sanctum', \App\Http\Middleware\EnsureVerified::class])->group(function () {
        Route::get('/networks',          [\App\Http\Controllers\Api\v1\Airtime\AirtimeController::class, 'networks']);
        Route::post('/network-lookup',   [\App\Http\Controllers\Api\v1\Airtime\AirtimeController::class, 'lookup']);
        Route::post('/purchase',         [\App\Http\Controllers\Api\v1\Airtime\AirtimeController::class, 'purchase'])->middleware('throttle:purchase');
        Route::get('/history',           [\App\Http\Controllers\Api\v1\Airtime\AirtimeController::class, 'history']);
        Route::get('/transactions',      [\App\Http\Controllers\Api\v1\Airtime\AirtimeController::class, 'history']);
    });

    // ── Data Services Endpoints (Milestone 3) ─────────────────────────────────
    Route::prefix('data')->middleware(['auth:sanctum', \App\Http\Middleware\EnsureVerified::class])->group(function () {
        Route::get('/networks',          [\App\Http\Controllers\Api\v1\Data\DataApiController::class, 'networks']);
        Route::post('/plans',            [\App\Http\Controllers\Api\v1\Data\DataApiController::class, 'plans']);
        Route::post('/purchase',         [\App\Http\Controllers\Api\v1\Data\DataApiController::class, 'purchase'])->middleware('throttle:purchase');
        Route::get('/history',           [\App\Http\Controllers\Api\v1\Data\DataApiController::class, 'history']);
        Route::get('/transactions',      [\App\Http\Controllers\Api\v1\Data\DataApiController::class, 'history']);
    });

    // ── Bills & Utilities Services Endpoints (Milestone 4) ────────────────────
    Route::prefix('bills')->middleware(['auth:sanctum', \App\Http\Middleware\EnsureVerified::class])->group(function () {
        // Electricity
        Route::get('/electricity/discos',          [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'electricityDiscos']);
        Route::post('/electricity/validate-meter', [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'validateMeter']);
        Route::post('/electricity/purchase',       [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'purchaseElectricity'])->middleware('throttle:purchase');

        // Cable TV
        Route::get('/cable/providers',             [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'cableProviders']);
        Route::post('/cable/plans',                [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'cablePlans']);
        Route::post('/cable/validate-card',        [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'validateSmartcard']);
        Route::post('/cable/purchase',             [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'purchaseCable'])->middleware('throttle:purchase');

        // Exam Pins
        Route::get('/exam-pins/types',             [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'examTypes']);
        Route::get('/exam-pins',                   [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'examTypes']);
        Route::post('/exam-pins/purchase',         [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'purchaseExamPin'])->middleware('throttle:purchase');
        Route::post('/exam-pins/buy',              [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'purchaseExamPin'])->middleware('throttle:purchase');
        Route::post('/exam-pins',                  [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'purchaseExamPin'])->middleware('throttle:purchase');
        Route::get('/exam-pins/history',          [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'examPinHistory']);
    });

    // ── Exam Pins Services Direct Endpoints (Supports /api/v1/exam-pins/*) ────
    Route::prefix('exam-pins')->middleware(['auth:sanctum', \App\Http\Middleware\EnsureVerified::class])->group(function () {
        Route::get('/types',                       [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'examTypes']);
        Route::get('/',                            [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'examTypes']);
        Route::post('/purchase',                   [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'purchaseExamPin'])->middleware('throttle:purchase');
        Route::post('/buy',                        [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'purchaseExamPin'])->middleware('throttle:purchase');
        Route::post('/',                           [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'purchaseExamPin'])->middleware('throttle:purchase');
        Route::get('/history',                     [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'examPinHistory']);
    });

    // ── Wallet & Payment Gateway Endpoints (Milestone 5) ──────────────────────
    Route::prefix('wallet')->middleware(['auth:sanctum', \App\Http\Middleware\EnsureVerified::class])->group(function () {
        Route::get('/balance',                     [\App\Http\Controllers\Api\v1\Wallet\WalletApiController::class, 'balance']);
        Route::get('/transactions',                [\App\Http\Controllers\Api\v1\Wallet\WalletApiController::class, 'transactions']);
        Route::get('/transactions/{reference}',    [\App\Http\Controllers\Api\v1\Wallet\WalletApiController::class, 'transactionDetails']);
    });

    Route::prefix('payments')->middleware(['auth:sanctum', \App\Http\Middleware\EnsureVerified::class])->group(function () {
        Route::post('/initialize',                 [\App\Http\Controllers\Api\v1\Payment\PaymentApiController::class, 'initializePayment'])->middleware('throttle:purchase');
        Route::post('/verify',                     [\App\Http\Controllers\Api\v1\Payment\PaymentApiController::class, 'verifyPayment'])->middleware('throttle:purchase');
        Route::get('/dva-accounts',                [\App\Http\Controllers\Api\v1\Payment\PaymentApiController::class, 'dvaAccounts']);
        Route::post('/manual-request',             [\App\Http\Controllers\Api\v1\Payment\PaymentApiController::class, 'manualFundingRequest'])->middleware('throttle:purchase');
        Route::post('/redeem-coupon',              [\App\Http\Controllers\Api\v1\Payment\PaymentApiController::class, 'redeemCoupon'])->middleware('throttle:purchase');
    });

    // ── Milestone 6: Specialized Services & Support APIs ─────────────────────
    // Public App Config, Onboarding & Pricing
    Route::get('/app-config',                      [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'appConfig']);
    Route::get('/config',                          [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'appConfig']);
    Route::get('/onboarding',                      [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'onboardingSlides']);
    Route::get('/onboarding-slides',               [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'onboardingSlides']);
    Route::get('/pricing',                         [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'publicPricing']);
    Route::get('/bulksms/pricing',                 [\App\Http\Controllers\Api\v1\BulkSms\BulkSmsApiController::class, 'pricing']);

    // Authenticated Extra Services
    Route::middleware(['auth:sanctum', \App\Http\Middleware\EnsureVerified::class])->group(function () {
        // Betting
        Route::get('/betting/platforms',           [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'bettingPlatforms']);
        Route::post('/betting/validate-account',   [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'validateBettingAccount']);
        Route::post('/betting/fund',               [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'fundBettingAccount'])->middleware('throttle:purchase');

        // Airtime to Cash
        Route::get('/airtime-to-cash/settings',    [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'airtimeToCashSettings']);
        Route::post('/airtime-to-cash/submit',     [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'submitAirtimeToCash'])->middleware('throttle:purchase');
        Route::get('/airtime-to-cash/history',     [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'airtimeToCashHistory']);

        // Voucher Printing
        Route::post('/vouchers/generate',          [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'generateVouchers'])->middleware('throttle:purchase');
        Route::get('/vouchers/history',            [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'voucherHistory']);

        // Referrals
        Route::get('/referrals/summary',           [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'referralSummary']);
        Route::get('/referrals/history',           [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'referralHistory']);
        Route::post('/referrals/withdraw',         [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'withdrawReferral'])->middleware('throttle:purchase');

        // Support
        Route::get('/support/contact',             [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'supportContact']);
        Route::post('/support/inquiry',            [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'submitSupportInquiry']);

        // KYC Verification
        Route::get('/kyc/status',                  [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'kycStatus']);
        Route::post('/kyc/submit',                 [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'submitKyc'])->middleware('throttle:pin-verify');

        // Beneficiaries (Airtime & Data)
        Route::prefix('beneficiaries')->group(function () {
            Route::get('/',                        [\App\Http\Controllers\Api\v1\Beneficiary\BeneficiaryApiController::class, 'index']);
            Route::post('/',                       [\App\Http\Controllers\Api\v1\Beneficiary\BeneficiaryApiController::class, 'store']);
            Route::delete('/{id}',                 [\App\Http\Controllers\Api\v1\Beneficiary\BeneficiaryApiController::class, 'destroy']);
        });

        // Push Notifications & Device Token
        Route::post('/user/device-token',          [\App\Http\Controllers\Api\v1\User\DeviceTokenController::class, 'updateDeviceToken']);
        Route::post('/user/device-token/remove',   [\App\Http\Controllers\Api\v1\User\DeviceTokenController::class, 'removeDeviceToken']);
        Route::delete('/user/device-token',        [\App\Http\Controllers\Api\v1\User\DeviceTokenController::class, 'removeDeviceToken']);
        Route::get('/notifications',               [\App\Http\Controllers\Api\v1\User\DeviceTokenController::class, 'notifications']);

        // Bulk SMS Messaging
        Route::prefix('bulksms')->group(function () {
            Route::get('/pricing',                 [\App\Http\Controllers\Api\v1\BulkSms\BulkSmsApiController::class, 'pricing']);
            Route::post('/preview',                [\App\Http\Controllers\Api\v1\BulkSms\BulkSmsApiController::class, 'preview']);
            Route::post('/send',                   [\App\Http\Controllers\Api\v1\BulkSms\BulkSmsApiController::class, 'send'])->middleware('throttle:purchase');
            Route::get('/history',                 [\App\Http\Controllers\Api\v1\BulkSms\BulkSmsApiController::class, 'history']);
            Route::get('/campaigns/{reference}',   [\App\Http\Controllers\Api\v1\BulkSms\BulkSmsApiController::class, 'campaignDetails']);
        });
    });

    // ── Direct PDF Downloads (supports Bearer header and ?token=... query string) ─
    Route::match(['get', 'post'], '/vouchers/download-pdf',  [\App\Http\Controllers\Api\v1\Extra\ExtraApiController::class, 'downloadVoucherPdf']);
    Route::match(['get', 'post'], '/exam-pins/download-pdf', [\App\Http\Controllers\Api\v1\Bills\BillsApiController::class, 'downloadExamPinPdf']);
});
