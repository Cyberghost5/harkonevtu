<?php

namespace App\Http\Controllers;

use App\Models\ApiLog;
use App\Models\AppSetting;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\FundingRequest;
use App\Models\ServiceTransaction;
use App\Models\VirtualAccount;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

use Illuminate\Routing\Controllers\HasMiddleware;

class WalletFundingController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            function ($request, $next) {
                $route = $request->route();
                if ($route) {
                    $routeName = $route->getName();
                    $map = [
                        'wallet.fund.gateway' => ['key' => 'service_funding_gateway', 'name' => 'Card / ATM Funding'],
                        'wallet.fund.auto'    => ['key' => 'service_funding_auto_bank', 'name' => 'Auto Bank Transfer (DVA)'],
                        'wallet.fund.manual'  => ['key' => 'service_funding_manual', 'name' => 'Manual Bank Funding'],
                        'wallet.fund.coupon'  => ['key' => 'service_funding_coupon', 'name' => 'Coupon Funding'],
                    ];
                    foreach ($map as $prefix => $info) {
                        if (str_starts_with($routeName, $prefix)) {
                            if (\App\Models\AppSetting::get($info['key'], '1') !== '1') {
                                if ($request->expectsJson()) {
                                    return response()->json(['success' => false, 'message' => $info['name'] . ' is currently disabled.'], 503);
                                }
                                return redirect()->route('dashboard')->with('error', $info['name'] . ' is currently disabled.');
                            }
                        }
                    }
                }
                return $next($request);
            }
        ];
    }
    /**
     * Calculate transaction fee for a given funding method.
     *
     * @param float $amount
     * @param string $method 'gateway' (card/ATM) or 'dva' (bank transfer)
     * @return array ['charge' => float, 'type' => string, 'value' => float]
     */
    public static function calculateFundingCharge(float $amount, string $method = 'gateway'): array
    {
        if ($method === 'dva') {
            $valRaw = AppSetting::get('tx_charge_bank');
            if ($valRaw === null || $valRaw === '') {
                $valRaw = AppSetting::get('transaction_charge_value', '0');
            }
            $type = AppSetting::get('tx_charge_bank_type') 
                ?? (str_contains((string) $valRaw, '%') ? 'percentage' : AppSetting::get('transaction_charge_type', 'flat'));
        } else {
            $valRaw = AppSetting::get('tx_charge_m2m');
            if ($valRaw === null || $valRaw === '') {
                $valRaw = AppSetting::get('transaction_charge_value', '0');
            }
            $type = AppSetting::get('tx_charge_m2m_type') 
                ?? (str_contains((string) $valRaw, '%') ? 'percentage' : AppSetting::get('transaction_charge_type', 'percentage'));
        }

        $isPercent  = ($type === 'percentage' || str_contains((string) $valRaw, '%'));
        $numericVal = (float) str_replace(['%', ' '], '', (string) $valRaw);

        if ($numericVal <= 0 || $amount <= 0) {
            return [
                'charge' => 0.0,
                'type'   => $isPercent ? 'percentage' : 'flat',
                'value'  => max(0.0, $numericVal),
            ];
        }

        if ($isPercent) {
            $charge = round(($amount * $numericVal) / 100, 2);
            return [
                'charge' => $charge,
                'type'   => 'percentage',
                'value'  => $numericVal,
            ];
        }

        return [
            'charge' => round($numericVal, 2),
            'type'   => 'flat',
            'value'  => $numericVal,
        ];
    }

    // ─── Pages ───────────────────────────────────────────────────────────────

    public function gateway(): View
    {
        $user          = auth()->user();
        $activeGateway = AppSetting::get('active_gateway', 'paystack');
        $chargeConfig  = self::calculateFundingCharge(1000, 'gateway');
        $chargeType    = $chargeConfig['type'];
        $chargeValue   = $chargeConfig['value'];

        $monnifyApiKey     = AppSetting::get('monnify_api_key');
        $monnifyContractNo = AppSetting::get('monnify_contract_no');
        $monnifyMode       = AppSetting::get('monnify_mode', 'sandbox');

        $publicKey = match ($activeGateway) {
            'flutterwave' => config('services.flutterwave.public_key'),
            'monnify'     => $monnifyApiKey,
            'payscribe'   => \App\Services\PayscribePaymentService::getPublicKey(),
            default       => config('services.paystack.public_key'),
        };

        $previousTx = WalletTransaction::where('user_id', $user->id)
            ->where('type', 'credit')
            ->whereJsonContains('metadata->source', 'gateway')
            ->latest()
            ->paginate(10);

        return view('wallet.fund-gateway', compact(
            'user', 'activeGateway', 'chargeType', 'chargeValue', 'publicKey', 'monnifyApiKey', 'monnifyContractNo', 'monnifyMode', 'previousTx'
        ));
    }

    public function manual(): View
    {
        $user     = auth()->user();
        $settings = AppSetting::getMany(['bank_name', 'bank_account_name', 'bank_account_number']);
        $bankAccounts = \App\Models\BankAccount::orderBy('id')->get();

        $previousRequests = FundingRequest::where('user_id', $user->id)
            ->latest()
            ->paginate(10);

        return view('wallet.fund-manual', compact('user', 'settings', 'bankAccounts', 'previousRequests'));
    }

    public function coupon(): View
    {
        $user = auth()->user();

        $previousRedemptions = CouponRedemption::where('user_id', $user->id)
            ->with('coupon')
            ->latest()
            ->paginate(10);

        return view('wallet.fund-coupon', compact('user', 'previousRedemptions'));
    }

    public function autoBankTransfer(): View
    {
        $user     = auth()->user();
        $accounts = VirtualAccount::where('user_id', $user->id)
            ->forEnabledGateways()
            ->get();

        return view('wallet.fund-auto', compact('user', 'accounts'));
    }

    // ─── Auto Bank Transfer: Generate DVA ────────────────────────────────────

    public function generateVirtualAccount(Request $request): JsonResponse
    {
        $request->merge(['bvn' => trim((string) $request->input('bvn', ''))]);

        $request->validate([
            'bvn' => ['required', 'string', 'digits:11', new \App\Rules\ValidBvn()],
        ]);

        $user                   = auth()->user();
        $bvn                    = $request->bvn; // Never stored in our DB - forwarded to providers only
        $results                = [];
        $errors                 = [];
        $kycVerifiedThisRequest = false;
        $newlyCreatedNibss      = false;

        $activeProviders = VirtualAccount::getActiveProviders();

        if (empty($activeProviders)) {
            return response()->json([
                'success' => false,
                'message' => 'Virtual account generation is currently disabled or no payment gateway is available.',
            ], 422);
        }

        // Verify BVN against active KYC provider before creating virtual accounts or verifying user
        $kycService = app(\App\Services\KycService::class);
        if ($user->kyc_status !== 'verified' && $kycService->isConfiguredForActiveProvider()) {
            $parts     = explode(' ', trim($user->name), 2);
            $firstname = trim($parts[0] ?? '');
            $lastname  = trim($parts[1] ?? '');

            if ($firstname === '' || $lastname === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Please update your full name (First and Last Name) in profile settings before verifying BVN.',
                ], 422);
            }

            $kycResult = $kycService->verifyIdentity('bvn', $bvn, $firstname, $lastname, $user);
            if (!$kycResult['status']) {
                $user->update(['kyc_status' => 'rejected']);
                return response()->json([
                    'success' => false,
                    'message' => $kycResult['message'] ?? 'BVN verification failed.',
                ], 422);
            }

            $kycVerifiedThisRequest = true;
        }

        // ── Paystack DVA (Wema Bank + Titan) ──────────────────────────────────
        if (in_array('paystack', $activeProviders)) {
            $paystackSecret = config('services.paystack.secret_key') ?: AppSetting::get('paystack_secret_key');
            try {
                $customerCode = $this->getOrCreatePaystackCustomer($user, $bvn);

                foreach (['wema-bank', 'titan-paystack'] as $bankCode) {
                    $existing = VirtualAccount::where('user_id', $user->id)
                        ->where('provider', 'paystack')
                        ->where('bank_code', $bankCode)
                        ->first();

                    if ($existing) {
                        $results[] = $existing->only(['id', 'provider', 'bank_name', 'bank_code', 'account_number', 'account_name']);
                        continue;
                    }

                    $payload = [
                        'customer'       => $customerCode,
                        'preferred_bank' => $bankCode,
                        'phone'          => $user->phone,
                    ];
                    $start = hrtime(true);
                    $resp = Http::withToken($paystackSecret)
                        ->timeout(20)
                        ->post('https://api.paystack.co/dedicated_account', $payload);
                    $duration = (int) ((hrtime(true) - $start) / 1e6);

                    \App\Models\ApiLog::record([
                        'user_id'     => $user->id,
                        'service'     => 'dva_generate',
                        'provider'    => 'paystack',
                        'reference'   => $bankCode,
                        'endpoint'    => 'https://api.paystack.co/dedicated_account',
                        'method'      => 'POST',
                        'payload'     => $payload,
                        'response'    => $resp->json(),
                        'http_status' => $resp->status(),
                        'duration_ms' => $duration,
                        'success'     => $resp->successful() && $resp->json('status') === true,
                    ]);

                    if ($resp->successful() && $resp->json('status') === true) {
                        $data = $resp->json('data');
                        $va   = VirtualAccount::create([
                            'user_id'        => $user->id,
                            'provider'       => 'paystack',
                            'bank_name'      => $data['bank']['name'],
                            'bank_code'      => $bankCode,
                            'account_number' => $data['account_number'],
                            'account_name'   => $data['account_name'],
                            'metadata'       => $data,
                        ]);
                        $results[] = $va->only(['id', 'provider', 'bank_name', 'bank_code', 'account_number', 'account_name']);
                    } else {
                        $errors[] = 'Paystack (' . $bankCode . '): ' . ($resp->json('message') ?? 'Request failed');
                    }
                }
            } catch (\Exception $e) {
                Log::error('Paystack DVA error', ['user_id' => $user->id, 'error' => $e->getMessage()]);
                $errors[] = 'Paystack: ' . $e->getMessage();
            }
        }

        // ── Flutterwave DVA ───────────────────────────────────────────────────
        if (in_array('flutterwave', $activeProviders)) {
            $flwSecret = config('services.flutterwave.secret_key') ?: AppSetting::get('flutterwave_secret_key');
            try {
                $existing = VirtualAccount::where('user_id', $user->id)
                    ->where('provider', 'flutterwave')
                    ->first();

                if ($existing) {
                    $results[] = $existing->only(['id', 'provider', 'bank_name', 'bank_code', 'account_number', 'account_name']);
                } else {
                    $payload = [
                        'email'        => $user->email,
                        'currency'     => 'NGN',
                        'is_permanent' => true,
                        'bvn'          => $bvn,
                        'tx_ref'       => 'DVA_FLW_' . $user->id . '_' . time(),
                        'narration'    => $user->name,
                    ];
                    $start = hrtime(true);
                    $resp = Http::withToken($flwSecret)
                        ->timeout(20)
                        ->post('https://api.flutterwave.com/v3/virtual-account-numbers', $payload);
                    $duration = (int) ((hrtime(true) - $start) / 1e6);

                    \App\Models\ApiLog::record([
                        'user_id'     => $user->id,
                        'service'     => 'dva_generate',
                        'provider'    => 'flutterwave',
                        'reference'   => $payload['tx_ref'],
                        'endpoint'    => 'https://api.flutterwave.com/v3/virtual-account-numbers',
                        'method'      => 'POST',
                        'payload'     => $payload,
                        'response'    => $resp->json(),
                        'http_status' => $resp->status(),
                        'duration_ms' => $duration,
                        'success'     => $resp->successful() && $resp->json('status') === 'success',
                    ]);

                    if ($resp->successful() && $resp->json('status') === 'success') {
                        $data = $resp->json('data');
                        $va   = VirtualAccount::create([
                            'user_id'        => $user->id,
                            'provider'       => 'flutterwave',
                            'bank_name'      => $data['bank_name'],
                            'bank_code'      => 'flutterwave_dva',
                            'account_number' => $data['account_number'],
                            'account_name'   => $data['account_name'] ?? $user->name,
                            'metadata'       => $data,
                        ]);
                        $results[] = $va->only(['id', 'provider', 'bank_name', 'bank_code', 'account_number', 'account_name']);
                    } else {
                        $errors[] = 'Flutterwave: ' . ($resp->json('message') ?? 'Request failed');
                    }
                }
            } catch (\Exception $e) {
                Log::error('Flutterwave DVA error', ['user_id' => $user->id, 'error' => $e->getMessage()]);
                $errors[] = 'Flutterwave: ' . $e->getMessage();
            }
        }

        // ── Monnify DVA ──────────────────────────────────────────────────────
        if (in_array('monnify', $activeProviders)) {
            try {
                // Check if we already have monnify accounts
                $existing = VirtualAccount::where('user_id', $user->id)
                    ->where('provider', 'monnify')
                    ->get();

                if ($existing->isNotEmpty()) {
                    foreach ($existing as $acc) {
                        $results[] = $acc->only(['id', 'provider', 'bank_name', 'bank_code', 'account_number', 'account_name']);
                    }
                } else {
                    $data = \App\Services\MonnifyService::generateReservedAccounts($user, $bvn);
                    $accountsList = [];
                    if (!empty($data['accounts']) && is_array($data['accounts'])) {
                        $accountsList = $data['accounts'];
                    } elseif (!empty($data['accountNumber'])) {
                        $accountsList = [$data];
                    }

                    foreach ($accountsList as $acc) {
                        $va = VirtualAccount::updateOrCreate(
                            [
                                'user_id'        => $user->id,
                                'provider'       => 'monnify',
                                'account_number' => $acc['accountNumber'],
                            ],
                            [
                                'bank_name'    => $acc['bankName'] ?? 'Monnify Bank',
                                'bank_code'    => $acc['bankCode'] ?? null,
                                'account_name' => $acc['accountName'] ?? $user->name,
                                'metadata'     => $acc,
                            ]
                        );
                        $results[] = $va->only(['id', 'provider', 'bank_name', 'bank_code', 'account_number', 'account_name']);
                        if ($va->wasRecentlyCreated) {
                            $newlyCreatedNibss = true;
                        }
                    }
                }
            } catch (\Exception $e) {
                Log::error('Monnify DVA error', ['user_id' => $user->id, 'error' => $e->getMessage()]);
                $errors[] = 'Monnify: ' . $e->getMessage();
            }
        }

        // ── PayScribe DVA (9PSB & PalmPay) ───────────────────────────────────
        if (in_array('payscribe', $activeProviders)) {
            try {
                $existing = VirtualAccount::where('user_id', $user->id)
                    ->where('provider', 'payscribe')
                    ->get();

                if ($existing->isNotEmpty()) {
                    foreach ($existing as $acc) {
                        $results[] = $acc->only(['id', 'provider', 'bank_name', 'bank_code', 'account_number', 'account_name']);
                    }
                } else {
                    $data = \App\Services\PayscribePaymentService::generateVirtualAccounts($user, $bvn);
                    $accountsList = $data['accounts'] ?? [];

                    foreach ($accountsList as $acc) {
                        $va = VirtualAccount::updateOrCreate(
                            [
                                'user_id'        => $user->id,
                                'provider'       => 'payscribe',
                                'account_number' => $acc['account_number'],
                            ],
                            [
                                'bank_name'    => $acc['bank_name'] ?? 'PayScribe Bank',
                                'bank_code'    => $acc['bank_code'] ?? null,
                                'account_name' => $acc['account_name'] ?? $user->name,
                                'metadata'     => $acc,
                            ]
                        );
                        $results[] = $va->only(['id', 'provider', 'bank_name', 'bank_code', 'account_number', 'account_name']);
                        if ($va->wasRecentlyCreated) {
                            $newlyCreatedNibss = true;
                        }
                    }
                }
            } catch (\Exception $e) {
                Log::error('PayScribe DVA error', ['user_id' => $user->id, 'error' => $e->getMessage()]);
                $errors[] = 'PayScribe: ' . $e->getMessage();
            }
        }

        if (empty($results)) {
            return response()->json([
                'success' => false,
                'message' => 'Could not generate virtual accounts. ' . (!empty($errors) ? implode(' | ', $errors) : 'No payment gateways are currently active.'),
            ], 422);
        }

        if ($user->kyc_status !== 'verified' && ($kycVerifiedThisRequest || $newlyCreatedNibss)) {
            $user->update(['kyc_status' => 'verified']);
        }

        return response()->json(['success' => true, 'accounts' => $results]);
    }

    private function getOrCreatePaystackCustomer(\App\Models\User $user, string $bvn): string
    {
        // Re-use stored customer code if we already created a Paystack DVA
        $existing = VirtualAccount::where('user_id', $user->id)
            ->where('provider', 'paystack')
            ->whereNotNull('metadata')
            ->first();

        if ($existing) {
            $code = $existing->metadata['customer']['customer_code']
                 ?? $existing->metadata['customer_code']
                 ?? null;
            if ($code) return $code;
        }

        $nameParts = explode(' ', $user->name, 2);
        $secretKey = config('services.paystack.secret_key') ?: AppSetting::get('paystack_secret_key');

        // Create customer on Paystack
        $start = hrtime(true);
        $payload = [
            'email'      => $user->email,
            'first_name' => $nameParts[0],
            'last_name'  => $nameParts[1] ?? '',
            'phone'      => $user->phone ?? '',
        ];
        $resp = Http::withToken($secretKey)
            ->timeout(20)
            ->post('https://api.paystack.co/customer', $payload);
        $duration = (int) ((hrtime(true) - $start) / 1e6);

        \App\Models\ApiLog::record([
            'user_id'     => $user->id,
            'service'     => 'dva_customer_create',
            'provider'    => 'paystack',
            'reference'   => 'dva_cust_' . $user->id,
            'endpoint'    => 'https://api.paystack.co/customer',
            'method'      => 'POST',
            'payload'     => $payload,
            'response'    => $resp->json(),
            'http_status' => $resp->status(),
            'duration_ms' => $duration,
            'success'     => $resp->successful() && $resp->json('status') === true,
        ]);

        if (!$resp->successful() || !$resp->json('status')) {
            throw new \RuntimeException($resp->json('message') ?? 'Failed to create Paystack customer');
        }

        $customerCode = $resp->json('data.customer_code');

        // Submit BVN for identity validation (best-effort, non-blocking)
        // Http::withToken(config('services.paystack.secret_key'))
        //     ->timeout(20)
        //     ->post("https://api.paystack.co/customer/{$customerCode}/identification", [
        //         'country'    => 'NG',
        //         'type'       => 'bvn',
        //         'value'      => $bvn,
        //         'first_name' => $nameParts[0],
        //         'last_name'  => $nameParts[1] ?? '',
        //     ]);

        return $customerCode;
    }

    // ─── Gateway: Initiate ────────────────────────────────────────────────────

    /**
     * Create a pending transaction and return the gateway config to the JS client.
     */
    public function initiateGateway(Request $request): JsonResponse
    {
        $request->validate([
            'amount' => ['required', 'numeric', 'min:500', 'max:1000000'],
        ]);

        $user         = auth()->user();
        $amount       = (float) $request->amount;
        $chargeConfig = self::calculateFundingCharge($amount, 'gateway');
        $charge       = $chargeConfig['charge'];
        $total        = $amount + $charge;
        $gateway      = AppSetting::get('active_gateway', 'paystack');
        $prefix   = match($gateway) {
            'flutterwave' => 'FLW',
            'monnify'     => 'MNY',
            'payscribe'   => 'PSC',
            default       => 'PST',
        };
        $reference = $prefix . strtoupper(Str::random(10)) . time();

        // Store intent in cache - no pending tx written to DB
        Cache::put('funding_intent_' . $reference, [
            'user_id' => $user->id,
            'amount'  => $amount,
            'charge'  => $charge,
            'total'   => $total,
            'gateway' => $gateway,
        ], now()->addHour());

        // Cache the latest funding reference for user & session so short redirect (/ps/cb) recovers it seamlessly
        session(['latest_funding_reference' => $reference]);
        Cache::put('user_latest_funding_ref_' . $user->id, $reference, now()->addHour());

        $checkoutUrl   = null;
        $checkoutToken = null;

        if ($gateway === 'payscribe') {
            $session = \App\Services\PayscribePaymentService::createCheckoutSession([
                'title'        => $reference,
                'description'  => 'Wallet funding payment for ' . $user->name,
                'reference'    => $reference,
                'amount'       => $total,
                'name'         => $user->name,
                'email'        => $user->email,
                'phone'        => $user->phone ?? '',
                'redirect_url' => url('/ps/cb'),
                'metadata'     => [
                    'user_id'   => $user->id,
                    'reference' => $reference,
                ],
            ]);

            if (!$session['success']) {
                Cache::forget('funding_intent_' . $reference);
                return response()->json([
                    'message' => $session['message'] ?: 'Failed to initialize PayScribe checkout session.',
                ], 422);
            }

            $checkoutUrl   = $session['checkout_url'] ?? null;
            $checkoutToken = $session['token'] ?? null;
        }

        return response()->json([
            'reference'    => $reference,
            'amount'       => $amount,
            'charge'       => $charge,
            'total'        => $total,
            'gateway'      => $gateway,
            'checkout_url' => $checkoutUrl,
            'token'        => $checkoutToken,
        ]);
    }

    // ─── Gateway: Verify ─────────────────────────────────────────────────────

    public function verifyPaystack(Request $request): JsonResponse
    {
        $request->validate(['reference' => ['required', 'string', 'max:100']]);

        $intent = Cache::get('funding_intent_' . $request->reference);

        if (!$intent || $intent['user_id'] !== auth()->id() || ($intent['gateway'] ?? '') !== 'paystack') {
            return response()->json(['success' => false, 'message' => 'Invalid or expired payment reference.'], 404);
        }

        $secretKey = config('services.paystack.secret_key') ?: AppSetting::get('paystack_secret_key');
        $startTime = hrtime(true);
        $response = Http::withToken($secretKey)
            ->timeout(15)
            ->get("https://api.paystack.co/transaction/verify/{$request->reference}");
        $durationMs = (int) round((hrtime(true) - $startTime) / 1e6);

        $success = $response->successful() && $response->json('status') === true;

        \App\Models\ApiLog::record([
            'user_id' => auth()->id(),
            'service' => 'funding',
            'provider' => 'paystack',
            'reference' => $request->reference,
            'endpoint' => "https://api.paystack.co/transaction/verify/{$request->reference}",
            'method' => 'GET',
            'payload' => ['reference' => $request->reference],
            'response' => $response->json() ?? ['raw' => $response->body()],
            'http_status' => $response->status(),
            'duration_ms' => $durationMs,
            'success' => $success
        ]);

        if (!$response->successful()) {
            return response()->json(['success' => false, 'message' => 'Could not reach Paystack. Please contact support.'], 502);
        }

        $data = $response->json('data');

        if (($data['status'] ?? '') !== 'success' || strtoupper((string) ($data['currency'] ?? '')) !== 'NGN' || ($data['reference'] ?? '') !== $request->reference) {
            return response()->json(['success' => false, 'message' => 'Payment was not completed, reference mismatch, or currency mismatch.'], 422);
        }

        $paidNaira = ($data['amount'] ?? 0) / 100;
        if ($paidNaira < $intent['total']) {
            return response()->json(['success' => false, 'message' => 'Amount mismatch. Contact support with reference: ' . $request->reference], 422);
        }

        return $this->creditAndRespond($request->reference, $intent);
    }

    public function verifyFlutterwave(Request $request): JsonResponse
    {
        $request->validate([
            'reference'      => ['required', 'string', 'max:100'],
            'transaction_id' => ['required', 'max:100'],  // Flutterwave sends this as integer
        ]);

        $intent = Cache::get('funding_intent_' . $request->reference);

        if (!$intent || $intent['user_id'] !== auth()->id() || ($intent['gateway'] ?? '') !== 'flutterwave') {
            return response()->json(['success' => false, 'message' => 'Invalid or expired payment reference.'], 404);
        }

        $flwSecret = config('services.flutterwave.secret_key') ?: AppSetting::get('flutterwave_secret_key');
        $startTime = hrtime(true);
        $response = Http::withToken($flwSecret)
            ->timeout(15)
            ->get("https://api.flutterwave.com/v3/transactions/{$request->transaction_id}/verify");
        $durationMs = (int) round((hrtime(true) - $startTime) / 1e6);

        $success = $response->successful() && $response->json('status') === 'success';

        \App\Models\ApiLog::record([
            'user_id' => auth()->id(),
            'service' => 'funding',
            'provider' => 'flutterwave',
            'reference' => $request->reference,
            'endpoint' => "https://api.flutterwave.com/v3/transactions/{$request->transaction_id}/verify",
            'method' => 'GET',
            'payload' => ['transaction_id' => $request->transaction_id, 'reference' => $request->reference],
            'response' => $response->json() ?? ['raw' => $response->body()],
            'http_status' => $response->status(),
            'duration_ms' => $durationMs,
            'success' => $success
        ]);

        if (!$response->successful()) {
            return response()->json(['success' => false, 'message' => 'Could not reach Flutterwave. Please contact support.'], 502);
        }

        $data = $response->json('data');

        if (($data['status'] ?? '') !== 'successful') {
            return response()->json(['success' => false, 'message' => 'Payment was not completed.'], 422);
        }

        if ((float) ($data['amount'] ?? 0) < $intent['total'] || strtoupper((string) ($data['currency'] ?? '')) !== 'NGN' || ($data['tx_ref'] ?? '') !== $request->reference) {
            return response()->json(['success' => false, 'message' => 'Amount, reference, or currency mismatch. Contact support.'], 422);
        }

        return $this->creditAndRespond($request->reference, $intent);
    }

    public function verifyMonnify(Request $request): JsonResponse
    {
        $request->validate(['reference' => ['required', 'string', 'max:100']]);

        $intent = Cache::get('funding_intent_' . $request->reference);

        if (!$intent || $intent['user_id'] !== auth()->id() || ($intent['gateway'] ?? '') !== 'monnify') {
            return response()->json(['success' => false, 'message' => 'Invalid or expired payment reference.'], 404);
        }

        try {
            $accessToken = \App\Services\MonnifyService::getAccessToken();
            if (!$accessToken) {
                return response()->json(['success' => false, 'message' => 'Could not authenticate with Monnify.'], 500);
            }

            $mode = AppSetting::get('monnify_mode', 'sandbox');
            $baseUrl = $mode === 'production' ? 'https://api.monnify.com' : 'https://sandbox.monnify.com';
            $url = $baseUrl . '/api/v2/transactions/find-by-ref?paymentReference=' . urlencode($request->reference);

            $startTime = hrtime(true);
            $response = Http::withToken($accessToken)
                ->timeout(15)
                ->get($url);
            $durationMs = (int) round((hrtime(true) - $startTime) / 1e6);

            $body = $response->json() ?? [];
            $paymentStatus = strtoupper($body['responseBody']['paymentStatus'] ?? $body['responseBody']['paymentResult'] ?? '');
            $currency      = strtoupper((string) ($body['responseBody']['currencyCode'] ?? 'NGN'));
            $amountPaid    = (float) ($body['responseBody']['amountPaid'] ?? 0);
            $success = $response->successful()
                && ($paymentStatus === 'PAID' || $paymentStatus === 'SUCCESSFUL')
                && $currency === 'NGN'
                && $amountPaid >= (float) $intent['total'];

            \App\Models\ApiLog::record([
                'user_id'          => auth()->id(),
                'service'          => 'funding',
                'provider'         => 'monnify',
                'reference'        => $request->reference,
                'endpoint'         => $url,
                'method'           => 'GET',
                'payload'          => ['reference' => $request->reference],
                'response'         => $body,
                'http_status'      => $response->status(),
                'duration_ms'      => $durationMs,
                'success'          => $success
            ]);

            if (!$success) {
                return response()->json(['success' => false, 'message' => 'Monnify payment verification failed or pending.'], 400);
            }

            return $this->creditAndRespond($request->reference, $intent);
        } catch (\Exception $e) {
            Log::error('Monnify verification exception', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Monnify verification error: ' . $e->getMessage()], 500);
        }
    }

    public function verifyPayscribe(Request $request): JsonResponse|RedirectResponse
    {
        $reference = (string) (
            $request->input('reference') 
            ?? $request->query('reference') 
            ?? $request->query('ref') 
            ?? session('latest_funding_reference')
            ?? (auth()->check() ? Cache::get('user_latest_funding_ref_' . auth()->id()) : null)
            ?? ''
        );
        $transId   = (string) ($request->input('trans_id') ?? $request->query('trans_id') ?? $request->query('transaction_id') ?? '');

        if (empty($reference) && !empty($transId)) {
            $reference = $transId;
        }

        $isJson = $request->expectsJson() || $request->isJson() || $request->ajax() || $request->isMethod('POST');

        if (empty($reference)) {
            if ($isJson) {
                return response()->json(['success' => false, 'message' => 'Payment reference is required.'], 422);
            }
            return redirect()->route('wallet.fund.gateway')->with('error', 'Payment reference is required.');
        }

        // Already credited by webhook or earlier verify
        if (WalletTransaction::where('reference', $reference)->exists() || (!empty($transId) && WalletTransaction::where('reference', $transId)->exists())) {
            if ($isJson) {
                return response()->json([
                    'success'  => true,
                    'message'  => 'Payment already processed and credited.',
                    'redirect' => route('dashboard'),
                ]);
            }
            return redirect()->route('dashboard')->with('success', 'Payment already processed and credited.');
        }

        $intent = Cache::get('funding_intent_' . $reference);

        if (!$intent || $intent['user_id'] !== auth()->id() || ($intent['gateway'] ?? '') !== 'payscribe') {
            if ($isJson) {
                return response()->json(['success' => false, 'message' => 'Invalid or expired payment reference.'], 404);
            }
            return redirect()->route('wallet.fund.gateway')->with('error', 'Invalid or expired payment reference.');
        }

        $result = \App\Services\PayscribePaymentService::verifyTransaction($reference, $transId ?: null);

        if (!$result['success'] || !$result['paid']) {
            // Check if webhook already processed in background while verify was running
            if (WalletTransaction::where('reference', $reference)->exists() || (!empty($transId) && WalletTransaction::where('reference', $transId)->exists())) {
                if ($isJson) {
                    return response()->json([
                        'success'  => true,
                        'message'  => 'Payment already processed and credited.',
                        'redirect' => route('dashboard'),
                    ]);
                }
                return redirect()->route('dashboard')->with('success', 'Payment already processed and credited.');
            }

            $rawMsg = $result['message'] ?? '';
            if (stripos($rawMsg, 'does not exist') !== false || stripos($rawMsg, 'not found') !== false) {
                $msg = 'Your payment is being confirmed by PayScribe. Once confirmed, your wallet will be credited automatically via webhook.';
            } else {
                $msg = $rawMsg ?: 'PayScribe payment verification failed or payment is not completed.';
            }

            if ($isJson) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->route('wallet.fund.gateway')->with('info', $msg);
        }

        if ((float) $result['amount'] < (float) $intent['total']) {
            $msg = 'Amount mismatch. Expected ₦' . number_format($intent['total'], 2) . ' but got ₦' . number_format($result['amount'], 2);
            if ($isJson) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->route('wallet.fund.gateway')->with('error', $msg);
        }

        if ($isJson) {
            return $this->creditAndRespond($reference, $intent);
        }

        try {
            $this->performCredit($reference, $intent);
        } catch (\RuntimeException) {
            // Already processed
        }

        $formatted = '₦' . number_format((float) $intent['amount'], 2);
        return redirect()->route('dashboard')->with('success', $formatted . ' has been added to your wallet.');
    }

    /**
     * Core credit logic - shared by AJAX verify, redirect callback, and webhooks.
     * Uses pessimistic wallet row lock + locked reference check inside DB::transaction.
     * Returns the new wallet balance, or throws \RuntimeException('already_processed').
     */
    private function performCredit(string $reference, array $intent, array $altReferences = []): float
    {
        $refsToCheck = array_values(array_unique(array_filter(array_merge([$reference], $altReferences))));

        DB::transaction(function () use ($reference, $intent, $refsToCheck) {
            $wallet = Wallet::where('user_id', $intent['user_id'])->lockForUpdate()->first();
            if (!$wallet) {
                throw new \RuntimeException('wallet_not_found');
            }

            if (WalletTransaction::whereIn('reference', $refsToCheck)->lockForUpdate()->exists()) {
                throw new \RuntimeException('already_processed');
            }

            $before = (float) $wallet->balance;

            WalletTransaction::create([
                'user_id'        => $intent['user_id'],
                'wallet_id'      => $wallet->id,
                'type'           => 'credit',
                'amount'         => $intent['amount'],
                'balance_before' => $before,
                'balance_after'  => $before + (float) $intent['amount'],
                'description'    => 'Wallet funding via ' . ucfirst($intent['gateway']),
                'reference'      => $reference,
                'status'         => 'success',
                'metadata'       => [
                    'source'  => 'gateway',
                    'gateway' => $intent['gateway'],
                    'charge'  => $intent['charge'],
                    'total'   => $intent['total'],
                ],
            ]);

            $wallet->increment('balance', $intent['amount']);
            $wallet->increment('total_funded', $intent['amount']);
        });

        foreach ($refsToCheck as $refKey) {
            Cache::forget('funding_intent_' . $refKey);
        }

        // OneSignal push notification to user
        try {
            $formatted = '₦' . number_format((float) $intent['amount'], 2);
            \App\Services\OneSignalService::sendNotificationToUser(
                (string) $intent['user_id'],
                'Wallet Credited',
                "Your wallet has been credited with {$formatted} via " . ucfirst($intent['gateway']) . '.',
                ['reference' => $reference, 'amount' => $intent['amount'], 'gateway' => $intent['gateway']]
            );
        } catch (\Throwable $e) {
            Log::warning('OneSignal notification error after wallet funding', ['error' => $e->getMessage()]);
        }

        return (float) Wallet::where('user_id', $intent['user_id'])->value('balance');
    }

    /**
     * AJAX response wrapper around performCredit (used by verifyPaystack/verifyFlutterwave).
     */
    private function creditAndRespond(string $reference, array $intent): JsonResponse
    {
        try {
            $newBalance = $this->performCredit($reference, $intent);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => 'Transaction already processed.'], 409);
        }

        $formatted = '₦' . number_format((float) $intent['amount'], 2);
        session()->flash('success', $formatted . ' has been added to your wallet.');

        return response()->json([
            'success'  => true,
            'message'  => $formatted . ' added to your wallet successfully.',
            'balance'  => '₦' . number_format($newBalance, 2),
            'redirect' => route('dashboard'),
        ]);
    }

    /**
     * Flutterwave redirect callback - handles bank-transfer / redirect-based payments
     * where the JS popup callback doesn't fire and Flutterwave navigates the page instead.
     *
     * Flutterwave appends: ?status=successful&tx_ref=...&transaction_id=...
     */
    public function flutterwaveRedirectCallback(Request $request): RedirectResponse
    {
        if ($request->query('status') !== 'successful') {
            return redirect()->route('wallet.fund.gateway')
                ->with('error', 'Payment was not completed.');
        }

        $txRef         = (string) $request->query('tx_ref', '');
        $transactionId = (string) $request->query('transaction_id', '');

        // Already credited by the JS verify path - go straight to dashboard
        if (WalletTransaction::where('reference', $txRef)->exists()) {
            return redirect()->route('dashboard');
        }

        $intent = Cache::get('funding_intent_' . $txRef);

        if (!$intent || $intent['user_id'] !== auth()->id() || ($intent['gateway'] ?? '') !== 'flutterwave') {
            return redirect()->route('wallet.fund.gateway')
                ->with('error', 'Invalid or expired payment reference.');
        }

        $flwSecret = config('services.flutterwave.secret_key') ?: AppSetting::get('flutterwave_secret_key');
        $response = Http::withToken($flwSecret)
            ->timeout(15)
            ->get("https://api.flutterwave.com/v3/transactions/{$transactionId}/verify");

        if (!$response->successful()) {
            return redirect()->route('wallet.fund.gateway')
                ->with('error', 'Could not reach Flutterwave. Please contact support.');
        }

        $data = $response->json('data');

        if (($data['status'] ?? '') !== 'successful') {
            return redirect()->route('wallet.fund.gateway')
                ->with('error', 'Payment was not completed.');
        }

        if ((float) ($data['amount'] ?? 0) < $intent['total'] || strtoupper((string) ($data['currency'] ?? '')) !== 'NGN' || ($data['tx_ref'] ?? '') !== $txRef) {
            return redirect()->route('wallet.fund.gateway')
                ->with('error', 'Amount, reference, or currency mismatch. Contact support.');
        }

        $formatted = '₦' . number_format((float) $intent['amount'], 2);

        try {
            $this->performCredit($txRef, $intent);
        } catch (\RuntimeException) {
            // Already processed - still redirect to dashboard
        }

        return redirect()->route('dashboard')
            ->with('success', $formatted . ' has been added to your wallet.');
    }

    // ─── Webhooks ─────────────────────────────────────────────────────────────

    /**
     * Fail closed if the gateway is disabled in admin settings.
     */
    private function ensureGatewayWebhookEnabled(
        string $provider,
        string $reference,
        array $payload,
        ?int $userId,
        string $endpoint
    ): ?\Illuminate\Http\Response {
        if (AppSetting::get("{$provider}_status", '1') === '1') {
            return null;
        }

        ApiLog::record([
            'user_id'     => $userId,
            'service'     => 'webhook',
            'provider'    => $provider,
            'reference'   => $reference,
            'endpoint'    => $endpoint,
            'method'      => 'POST',
            'payload'     => $payload,
            'response'    => ['status' => ucfirst($provider) . ' gateway is disabled'],
            'http_status' => 403,
            'duration_ms' => 0,
            'success'     => false,
        ]);

        return response('Gateway disabled.', 403);
    }

    /**
     * Reject cross-gateway references (e.g. a Payscribe PSC... ref submitted to /webhook/flutterwave).
     */
    private function hasGatewayMismatch(string $routeProvider, string $reference, ?array $intent): bool
    {
        if ($intent && ($intent['gateway'] ?? '') !== $routeProvider) {
            Log::critical('Cross-gateway webhook spoofing blocked (intent mismatch)', [
                'route_provider'  => $routeProvider,
                'intent_gateway'  => $intent['gateway'] ?? null,
                'reference'       => $reference,
            ]);
            return true;
        }

        $prefixMap = [
            'FLW' => 'flutterwave',
            'MNY' => 'monnify',
            'PSC' => 'payscribe',
            'PST' => 'paystack',
        ];
        $upperRef = strtoupper($reference);
        foreach ($prefixMap as $prefix => $expectedGateway) {
            if (str_starts_with($upperRef, $prefix) && $expectedGateway !== $routeProvider) {
                Log::critical('Cross-gateway webhook spoofing blocked (prefix mismatch)', [
                    'route_provider'   => $routeProvider,
                    'expected_gateway' => $expectedGateway,
                    'reference'        => $reference,
                ]);
                return true;
            }
        }

        $existingPending = WalletTransaction::where('reference', $reference)->first();
        $existingGateway = $existingPending?->metadata['gateway'] ?? null;
        if ($existingPending && is_string($existingGateway) && $existingGateway !== '' && !str_starts_with($existingGateway, $routeProvider)) {
            Log::critical('Cross-gateway webhook spoofing blocked (transaction gateway mismatch)', [
                'route_provider'   => $routeProvider,
                'existing_gateway' => $existingGateway,
                'reference'        => $reference,
            ]);
            return true;
        }

        return false;
    }

    /**
     * Calculate credit amount and fee split from verified gateway total paid.
     */
    private function computeGatewayCreditSplit(float $totalPaid): array
    {
        $chargeConfig = self::calculateFundingCharge($totalPaid, 'gateway');
        if ($chargeConfig['type'] === 'percentage' && $chargeConfig['value'] > 0) {
            $amount = round($totalPaid / (1 + ($chargeConfig['value'] / 100)), 2);
            $charge = round($totalPaid - $amount, 2);
        } else {
            $charge = min($totalPaid, $chargeConfig['charge']);
            $amount = max(0.0, $totalPaid - $charge);
        }

        return ['amount' => $amount, 'charge' => $charge];
    }

    /**
     * Paystack webhook - backup for browser-close edge cases.
     */
    public function paystackWebhook(Request $request): \Illuminate\Http\Response
    {
        $signature  = $request->header('x-paystack-signature');
        $payloadRaw = $request->getContent();
        $payload    = $request->all();

        $data       = $request->json('data') ?? [];
        $event      = $request->json('event') ?? '';
        $reference  = (string) ($data['reference'] ?? ('PAYSTACK_' . time()));
        $email      = $data['customer']['email'] ?? null;
        $user       = $email ? \App\Models\User::where('email', $email)->first() : null;

        if ($disabledResp = $this->ensureGatewayWebhookEnabled('paystack', $reference, $payload, $user?->id, route('webhook.paystack'))) {
            return $disabledResp;
        }

        $secretKey = config('services.paystack.secret_key') ?: AppSetting::get('paystack_secret_key');
        $isValid   = !empty($secretKey)
            && !empty($signature)
            && hash_equals(hash_hmac('sha512', $payloadRaw, (string) $secretKey), (string) $signature);

        ApiLog::record([
            'user_id'     => $user?->id,
            'service'     => 'webhook',
            'provider'    => 'paystack',
            'reference'   => $reference,
            'endpoint'    => route('webhook.paystack'),
            'method'      => 'POST',
            'payload'     => $payload,
            'response'    => ['status' => $isValid ? 'Paystack webhook received and verified' : 'Invalid Paystack signature', 'event' => $event],
            'http_status' => $isValid ? 200 : 401,
            'duration_ms' => 0,
            'success'     => $isValid,
        ]);

        if (!$isValid) {
            abort(401, 'Invalid Paystack signature.');
        }

        if ($event === 'charge.success') {
            $reference = (string) ($data['reference'] ?? '');
            if ($reference === '') {
                return response('ok');
            }

            if (WalletTransaction::where('reference', $reference)->exists()) {
                return response('ok');
            }

            $dvaHintAccount = $data['authorization']['receiver_bank_account_number']
                ?? $data['metadata']['receiver_account_number']
                ?? null;

            $intent = !$dvaHintAccount ? Cache::get('funding_intent_' . $reference) : null;
            if (!$dvaHintAccount && $this->hasGatewayMismatch('paystack', $reference, $intent)) {
                return response('Invalid gateway for reference.', 422);
            }

            // Always verify transaction directly with Paystack API
            $startTime = hrtime(true);
            $response  = Http::withToken((string) $secretKey)
                ->timeout(15)
                ->get("https://api.paystack.co/transaction/verify/{$reference}");
            $durationMs = (int) round((hrtime(true) - $startTime) / 1e6);

            $vData   = $response->json('data');
            $success = $response->successful()
                && $response->json('status') === true
                && is_array($vData)
                && strtolower((string) ($vData['status'] ?? '')) === 'success'
                && strtoupper((string) ($vData['currency'] ?? '')) === 'NGN'
                && ($vData['reference'] ?? '') === $reference;

            ApiLog::record([
                'user_id'     => $user?->id,
                'service'     => 'webhook_verify',
                'provider'    => 'paystack',
                'reference'   => $reference,
                'endpoint'    => "https://api.paystack.co/transaction/verify/{$reference}",
                'method'      => 'GET',
                'payload'     => ['reference' => $reference],
                'response'    => $response->json() ?? ['raw' => $response->body()],
                'http_status' => $response->status(),
                'duration_ms' => $durationMs,
                'success'     => $success,
            ]);

            if (!$success) {
                return response('ok');
            }

            $verifiedNaira = ((float) ($vData['amount'] ?? 0)) / 100;
            if ($verifiedNaira <= 0) {
                return response('ok');
            }

            $channel = $vData['channel'] ?? ($data['channel'] ?? '');
            $accountNumber = $vData['authorization']['receiver_bank_account_number']
                ?? $vData['metadata']['receiver_account_number']
                ?? $vData['dedicated_account']['account_number']
                ?? $data['authorization']['receiver_bank_account_number']
                ?? $data['metadata']['receiver_account_number']
                ?? $data['dedicated_account']['account_number']
                ?? null;

            $va = $accountNumber
                ? VirtualAccount::where('account_number', $accountNumber)->where('provider', 'paystack')->first()
                : null;

            if ($channel === 'dedicated_nuban' || $va) {
                if ($va) {
                    $chargeConfig = self::calculateFundingCharge($verifiedNaira, 'dva');
                    $charge       = $chargeConfig['charge'];
                    $creditAmount = max(0.0, $verifiedNaira - $charge);

                    $dvaIntent = [
                        'user_id' => $va->user_id,
                        'amount'  => $creditAmount,
                        'charge'  => $charge,
                        'total'   => $verifiedNaira,
                        'gateway' => 'paystack_dva',
                    ];
                    try { $this->performCredit($reference, $dvaIntent); } catch (\RuntimeException) {}
                } else {
                    Log::warning('Paystack DVA webhook: virtual account not matched in DB', ['account_number' => $accountNumber, 'reference' => $reference]);
                }
            } elseif ($intent) {
                if ($verifiedNaira >= (float) $intent['total']) {
                    try { $this->performCredit($reference, $intent); } catch (\RuntimeException) {}
                } else {
                    Log::critical('Paystack verified amount mismatch', [
                        'reference'    => $reference,
                        'intent_total' => $intent['total'],
                        'actual_paid'  => $verifiedNaira,
                    ]);
                }
            } else {
                $verifiedEmail = $vData['customer']['email'] ?? $email;
                $matchedUser   = $verifiedEmail ? \App\Models\User::where('email', $verifiedEmail)->first() : $user;
                if ($matchedUser) {
                    $split = $this->computeGatewayCreditSplit($verifiedNaira);
                    $fallbackIntent = [
                        'user_id' => $matchedUser->id,
                        'amount'  => $split['amount'],
                        'charge'  => $split['charge'],
                        'total'   => $verifiedNaira,
                        'gateway' => 'paystack',
                    ];
                    try { $this->performCredit($reference, $fallbackIntent); } catch (\RuntimeException) {}
                }
            }
        }

        return response('ok');
    }

    /**
     * Flutterwave webhook - backup for browser-close edge cases.
     */
    public function flutterwaveWebhook(Request $request): \Illuminate\Http\Response
    {
        $hash      = $request->header('verif-hash');
        $payload   = $request->all();
        $data      = $request->json('data') ?? [];
        $event     = (string) ($request->json('event') ?? ($payload['event'] ?? ''));
        $reference = (string) ($data['tx_ref'] ?? $data['flw_ref'] ?? ('FLW_' . time()));
        $email     = $data['customer']['email'] ?? null;
        $user      = $email ? \App\Models\User::where('email', $email)->first() : null;

        if ($disabledResp = $this->ensureGatewayWebhookEnabled('flutterwave', $reference, $payload, $user?->id, route('webhook.flutterwave'))) {
            return $disabledResp;
        }

        $expectedHash = config('services.flutterwave.hash') ?: AppSetting::get('flutterwave_hash');
        $isValid      = !empty($expectedHash)
            && !empty($hash)
            && hash_equals((string) $expectedHash, (string) $hash);

        ApiLog::record([
            'user_id'     => $user?->id,
            'service'     => 'webhook',
            'provider'    => 'flutterwave',
            'reference'   => $reference,
            'endpoint'    => route('webhook.flutterwave'),
            'method'      => 'POST',
            'payload'     => $payload,
            'response'    => ['status' => $isValid ? 'Flutterwave webhook received and verified' : 'Invalid verif-hash', 'event' => $event],
            'http_status' => $isValid ? 200 : 401,
            'duration_ms' => 0,
            'success'     => $isValid,
        ]);

        if (!$isValid) {
            abort(401, 'Invalid Flutterwave signature.');
        }

        $eventAllowed = ($event === '' || $event === 'charge.completed');
        if ($eventAllowed && strtolower((string) ($data['status'] ?? '')) === 'successful') {
            $transactionId = $data['id'] ?? null;
            $flwSecret     = config('services.flutterwave.secret_key') ?: AppSetting::get('flutterwave_secret_key');

            if (empty($transactionId) || empty($flwSecret)) {
                Log::warning('Flutterwave webhook missing transaction ID or secret key', [
                    'reference'      => $reference,
                    'has_tx_id'      => !empty($transactionId),
                    'has_secret_key' => !empty($flwSecret),
                ]);
                return response('ok');
            }

            $dvaAccountNumber = $data['virtual_account_number']
                ?? $data['meta']['account_number']
                ?? $data['account']['account_number']
                ?? null;

            if (!$dvaAccountNumber) {
                $txRef = (string) ($data['tx_ref'] ?? '');
                if ($txRef === '') {
                    return response('ok');
                }
                if (WalletTransaction::where('reference', $txRef)->exists()) {
                    return response('ok');
                }
                $intent = Cache::get('funding_intent_' . $txRef);
                if ($this->hasGatewayMismatch('flutterwave', $txRef, $intent)) {
                    return response('Invalid gateway for reference.', 422);
                }
            } else {
                $txRef  = '';
                $intent = null;
            }

            // Always verify transaction directly against Flutterwave API
            $startTime = hrtime(true);
            $response  = Http::withToken((string) $flwSecret)
                ->timeout(15)
                ->get("https://api.flutterwave.com/v3/transactions/{$transactionId}/verify");
            $durationMs = (int) round((hrtime(true) - $startTime) / 1e6);

            $vData   = $response->json('data');
            $success = $response->successful()
                && ($response->json('status') === 'success')
                && is_array($vData)
                && strtolower((string) ($vData['status'] ?? '')) === 'successful'
                && strtoupper((string) ($vData['currency'] ?? '')) === 'NGN';

            ApiLog::record([
                'user_id'     => $user?->id,
                'service'     => 'webhook_verify',
                'provider'    => 'flutterwave',
                'reference'   => $txRef ?: $reference,
                'endpoint'    => "https://api.flutterwave.com/v3/transactions/{$transactionId}/verify",
                'method'      => 'GET',
                'payload'     => ['transaction_id' => $transactionId, 'tx_ref' => $txRef],
                'response'    => $response->json() ?? ['raw' => $response->body()],
                'http_status' => $response->status(),
                'duration_ms' => $durationMs,
                'success'     => $success,
            ]);

            if (!$success) {
                return response('ok');
            }

            $verifiedAmount = (float) ($vData['amount'] ?? 0);
            if ($verifiedAmount <= 0) {
                return response('ok');
            }

            if (!$dvaAccountNumber) {
                $dvaAccountNumber = $vData['virtual_account_number']
                    ?? $vData['meta']['account_number']
                    ?? null;
            }

            if ($dvaAccountNumber) {
                $creditRef = (string) ($vData['flw_ref'] ?? $data['flw_ref'] ?? ('FLW_DVA_' . $transactionId));
                $altRefs   = array_values(array_unique(array_filter([$data['flw_ref'] ?? null, $vData['tx_ref'] ?? null, 'FLW_DVA_' . $transactionId])));
                $va        = VirtualAccount::where('account_number', $dvaAccountNumber)
                    ->where('provider', 'flutterwave')
                    ->first();

                if ($va) {
                    $chargeConfig = self::calculateFundingCharge($verifiedAmount, 'dva');
                    $charge       = $chargeConfig['charge'];
                    $creditAmount = max(0.0, $verifiedAmount - $charge);

                    $dvaIntent = [
                        'user_id' => $va->user_id,
                        'amount'  => $creditAmount,
                        'charge'  => $charge,
                        'total'   => $verifiedAmount,
                        'gateway' => 'flutterwave_dva',
                    ];
                    try { $this->performCredit($creditRef, $dvaIntent, $altRefs); } catch (\RuntimeException) {}
                }
            } else {
                // Enforce exact tx_ref match with Flutterwave's verified transaction
                if (($vData['tx_ref'] ?? '') !== $txRef) {
                    Log::critical('Flutterwave verified tx_ref mismatch', [
                        'webhook_tx_ref'  => $txRef,
                        'verified_tx_ref' => $vData['tx_ref'] ?? null,
                        'transaction_id'  => $transactionId,
                    ]);
                    return response('Reference mismatch.', 422);
                }

                $altRefs = array_values(array_filter([$vData['flw_ref'] ?? null]));

                if ($intent) {
                    if ($verifiedAmount >= (float) $intent['total']) {
                        try { $this->performCredit($txRef, $intent, $altRefs); } catch (\RuntimeException) {}
                    } else {
                        Log::critical('Flutterwave verified amount mismatch', [
                            'reference'    => $txRef,
                            'intent_total' => $intent['total'],
                            'actual_paid'  => $verifiedAmount,
                        ]);
                    }
                } else {
                    $verifiedEmail = $vData['customer']['email'] ?? $email;
                    $matchedUser   = $verifiedEmail ? \App\Models\User::where('email', $verifiedEmail)->first() : $user;
                    if ($matchedUser) {
                        $split = $this->computeGatewayCreditSplit($verifiedAmount);
                        $fallbackIntent = [
                            'user_id' => $matchedUser->id,
                            'amount'  => $split['amount'],
                            'charge'  => $split['charge'],
                            'total'   => $verifiedAmount,
                            'gateway' => 'flutterwave',
                        ];
                        try { $this->performCredit($txRef, $fallbackIntent, $altRefs); } catch (\RuntimeException) {}
                    }
                }
            }
        }

        return response('ok');
    }

    /**
     * Monnify webhook - handle reserved account incoming transfer notifications.
     */
    public function monnifyWebhook(Request $request): \Illuminate\Http\Response
    {
        $signature  = $request->header('monnify-signature');
        $payloadRaw = $request->getContent();
        $payload    = $request->all();

        $eventType = $request->json('eventType') ?? '';
        $eventData = $request->json('eventData') ?? [];
        $reference = (string) ($eventData['transactionReference'] ?? $eventData['paymentReference'] ?? ('MONNIFY_' . time()));
        $email     = $eventData['customer']['email'] ?? null;
        $user      = $email ? \App\Models\User::where('email', $email)->first() : null;

        if ($disabledResp = $this->ensureGatewayWebhookEnabled('monnify', $reference, $payload, $user?->id, route('webhook.monnify'))) {
            return $disabledResp;
        }

        $secretKey = AppSetting::get('monnify_secret_key') ?: config('services.monnify.secret_key');
        $isValid   = !empty($secretKey)
            && !empty($signature)
            && hash_equals(hash_hmac('sha512', $payloadRaw, (string) $secretKey), (string) $signature);

        ApiLog::record([
            'user_id'     => $user?->id,
            'service'     => 'webhook',
            'provider'    => 'monnify',
            'reference'   => $reference,
            'endpoint'    => route('webhook.monnify'),
            'method'      => 'POST',
            'payload'     => $payload,
            'response'    => ['status' => $isValid ? 'Monnify webhook received and verified' : 'Invalid Monnify signature', 'eventType' => $eventType],
            'http_status' => $isValid ? 200 : 401,
            'duration_ms' => 0,
            'success'     => $isValid,
        ]);

        if (!$isValid) {
            abort(401, 'Invalid Monnify signature.');
        }

        if ($eventType === 'SUCCESSFUL_TRANSACTION') {
            $txRef      = (string) ($eventData['transactionReference'] ?? '');
            $paymentRef = (string) ($eventData['paymentReference'] ?? '');
            if ($txRef === '' && $paymentRef === '') {
                return response('ok');
            }

            $destAccount   = $eventData['destinationAccountInformation'] ?? null;
            $accountNumber = $destAccount['accountNumber'] ?? null;
            $creditRef     = $accountNumber ? ($txRef ?: $paymentRef) : ($paymentRef ?: $txRef);

            if (WalletTransaction::where('reference', $creditRef)->exists()) {
                return response('ok');
            }

            $intent = !$accountNumber && $paymentRef !== '' ? Cache::get('funding_intent_' . $paymentRef) : null;
            if (!$accountNumber && $this->hasGatewayMismatch('monnify', $creditRef, $intent)) {
                return response('Invalid gateway for reference.', 422);
            }

            // Always verify transaction directly with Monnify API
            $verify = \App\Services\MonnifyService::verifyTransaction($txRef ?: null, $paymentRef ?: null);
            if (!$verify['paid'] || strtoupper((string) ($verify['currency'] ?? '')) !== 'NGN' || (float) ($verify['amount'] ?? 0) <= 0) {
                return response('ok');
            }

            if (!$accountNumber && $txRef !== '' && !empty($verify['transaction_reference']) && $verify['transaction_reference'] !== $txRef) {
                Log::critical('Monnify verified transactionReference mismatch', [
                    'webhook_ref'  => $txRef,
                    'verified_ref' => $verify['transaction_reference'],
                ]);
                return response('Reference mismatch.', 422);
            }
            if (!$accountNumber && $paymentRef !== '' && !empty($verify['payment_reference']) && $verify['payment_reference'] !== $paymentRef) {
                Log::critical('Monnify verified paymentReference mismatch', [
                    'webhook_ref'  => $paymentRef,
                    'verified_ref' => $verify['payment_reference'],
                ]);
                return response('Reference mismatch.', 422);
            }
            if ($accountNumber && $txRef !== '' && !empty($verify['transaction_reference']) && $verify['transaction_reference'] !== $txRef) {
                Log::critical('Monnify DVA verified transactionReference mismatch', [
                    'webhook_ref'  => $txRef,
                    'verified_ref' => $verify['transaction_reference'],
                ]);
                return response('Reference mismatch.', 422);
            }

            $verifiedAmount = (float) $verify['amount'];
            $altRefs        = array_values(array_filter([$txRef, $paymentRef]));

            if ($accountNumber) {
                $va = VirtualAccount::where('account_number', $accountNumber)
                    ->where('provider', 'monnify')
                    ->first();

                if ($va) {
                    $chargeConfig = self::calculateFundingCharge($verifiedAmount, 'dva');
                    $charge       = $chargeConfig['charge'];
                    $creditAmount = max(0.0, $verifiedAmount - $charge);
                    $dvaIntent = [
                        'user_id' => $va->user_id,
                        'amount'  => $creditAmount,
                        'charge'  => $charge,
                        'total'   => $verifiedAmount,
                        'gateway' => 'monnify_dva',
                    ];
                    try {
                        $this->performCredit($creditRef, $dvaIntent, $altRefs);
                    } catch (\RuntimeException $e) {
                        Log::error('Monnify webhook processing failed', ['error' => $e->getMessage()]);
                    }
                }
            } elseif ($intent) {
                if ($verifiedAmount >= (float) $intent['total']) {
                    try {
                        $this->performCredit($creditRef, $intent, $altRefs);
                    } catch (\RuntimeException $e) {
                        Log::error('Monnify online checkout webhook failed', ['error' => $e->getMessage()]);
                    }
                } else {
                    Log::critical('Monnify verified amount mismatch', [
                        'reference'    => $creditRef,
                        'intent_total' => $intent['total'],
                        'actual_paid'  => $verifiedAmount,
                    ]);
                }
            } else {
                $verifiedEmail = $verify['customer_email'] ?? $email;
                $matchedUser   = $verifiedEmail ? \App\Models\User::where('email', $verifiedEmail)->first() : $user;
                if ($matchedUser) {
                    $split = $this->computeGatewayCreditSplit($verifiedAmount);
                    $fallbackIntent = [
                        'user_id' => $matchedUser->id,
                        'amount'  => $split['amount'],
                        'charge'  => $split['charge'],
                        'total'   => $verifiedAmount,
                        'gateway' => 'monnify',
                    ];
                    try { $this->performCredit($creditRef, $fallbackIntent, $altRefs); } catch (\RuntimeException) {}
                }
            }
        }

        return response('ok');
    }

    /**
     * PayScribe webhook - handle real-time collections payment notifications.
     */
    public function payscribeWebhook(Request $request): \Illuminate\Http\Response
    {
        $payload = $request->all();
        $data    = $request->json('data') ?? $payload;
        $event   = strtolower((string) (
            $payload['event_type']
            ?? $data['event_type']
            ?? $request->json('event_type')
            ?? $request->json('event')
            ?? $payload['event']
            ?? $data['event']
            ?? $request->header('x-payscribe-event')
            ?? $request->input('event')
            ?? ''
        ));

        $linkId  = (string) ($payload['link_id'] ?? $data['link_id'] ?? '');
        $transId = (string) (
            $payload['trans_id']
            ?? $data['trans_id']
            ?? $payload['transaction']['trans_id']
            ?? $data['transaction']['trans_id']
            ?? $payload['transaction']['id']
            ?? $data['transaction']['id']
            ?? ''
        );
        $eventId = (string) ($payload['event_id'] ?? $data['event_id'] ?? '');
        $email   = $payload['customer']['email'] ?? $data['customer']['email'] ?? $data['email'] ?? $payload['email'] ?? null;
        $user    = $email ? \App\Models\User::where('email', $email)->first() : null;

        $reference = (string) (
            $payload['ref'] ?? $data['ref'] ?? $data['reference'] ?? $payload['reference'] ?? ''
        );

        if ($reference === '' && $linkId !== '' && Cache::has('payscribe_link_' . $linkId)) {
            $reference = (string) Cache::get('payscribe_link_' . $linkId);
        }

        if ($reference === '') {
            $reference = $transId !== '' ? $transId : ($eventId !== '' ? $eventId : ($linkId !== '' ? ('PSC_' . $linkId) : ('PSC_' . time())));
        }

        if ($disabledResp = $this->ensureGatewayWebhookEnabled('payscribe', $reference, $payload, $user?->id, route('webhook.payscribe'))) {
            return $disabledResp;
        }

        $isValid = \App\Services\PayscribePaymentService::validateWebhookSignature($request);

        ApiLog::record([
            'user_id'     => $user?->id,
            'service'     => 'webhook',
            'provider'    => 'payscribe',
            'reference'   => $reference,
            'endpoint'    => route('webhook.payscribe'),
            'method'      => 'POST',
            'payload'     => $payload,
            'response'    => ['status' => $isValid ? 'PayScribe webhook received and verified' : 'Invalid PayScribe signature', 'event' => $event],
            'http_status' => $isValid ? 200 : 401,
            'duration_ms' => 0,
            'success'     => $isValid,
        ]);

        if (!$isValid) {
            abort(401, 'Invalid PayScribe signature.');
        }

        $statusStr = strtolower((string) ($payload['status'] ?? $data['status'] ?? $payload['transaction']['status'] ?? $data['transaction']['status'] ?? ''));
        $isSuccessEvent = in_array($event, [
            'payment_link.paid',
            'accounts.payments.status',
            'accounts.payment.status',
            'collection.successful',
            'collection.completed',
            'payment.successful',
            'successful',
            'success',
        ], true) || in_array($statusStr, ['success', 'successful', 'paid', 'completed'], true);

        if ($isSuccessEvent) {
            $accountType   = strtolower((string) ($payload['customer']['account_type'] ?? $data['customer']['account_type'] ?? ''));
            $isPaymentLink = ($event === 'payment_link.paid') || $linkId !== '';

            $dvaAccountNumber = (!$isPaymentLink && $accountType !== 'dynamic')
                ? ($payload['customer']['number']
                    ?? $data['customer']['number']
                    ?? $payload['customer']['account_number']
                    ?? $data['customer']['account_number']
                    ?? $payload['account_number']
                    ?? $data['account_number']
                    ?? $payload['virtual_account']['account_number']
                    ?? $data['virtual_account']['account_number']
                    ?? $payload['transaction']['account_number']
                    ?? null)
                : null;

            $dvaRef = $dvaAccountNumber
                ? (string) ($transId !== ''
                    ? $transId
                    : ($payload['transaction']['session_id'] ?? $data['transaction']['session_id'] ?? ($eventId !== '' ? $eventId : $reference)))
                : '';

            $creditRef = $dvaAccountNumber ? $dvaRef : $reference;
            if ($creditRef === '') {
                return response('ok');
            }

            if (WalletTransaction::where('reference', $creditRef)->exists() || ($transId !== '' && WalletTransaction::where('reference', $transId)->exists())) {
                return response('ok');
            }

            $intent = !$dvaAccountNumber ? Cache::get('funding_intent_' . $reference) : null;
            if (!$dvaAccountNumber && $this->hasGatewayMismatch('payscribe', $reference, $intent)) {
                return response('Invalid gateway for reference.', 422);
            }

            $va = $dvaAccountNumber
                ? VirtualAccount::where('account_number', $dvaAccountNumber)->where('provider', 'payscribe')->first()
                : null;

            // Verify transaction directly with PayScribe API
            $lookup       = $transId !== '' ? $transId : $reference;
            $verification = \App\Services\PayscribePaymentService::verifyTransaction($lookup, $transId ?: null);
            $vData        = is_array($verification['data'] ?? null) ? $verification['data'] : [];

            $verifiedCurrency = strtoupper((string) ($verification['currency'] ?? 'NGN'));
            $totalPaid        = 0.0;

            if ($verification['success'] && $verification['paid']) {
                $totalPaid = (float) ($verification['amount'] ?? 0);
            } elseif ($dvaAccountNumber && $va && empty($verification['status_found'])) {
                // Static DVA NIP transfers carry a verified HMAC X-Payscribe-Signature and target a bound VirtualAccount;
                // PayScribe's /requery endpoint may return 404 for passive NIP transfers not initiated as links.
                $totalPaid = (float) (
                    $payload['amount']
                    ?? $data['amount']
                    ?? $payload['transaction']['amount']
                    ?? $data['transaction']['amount']
                    ?? 0
                );
                $verifiedCurrency = strtoupper((string) ($payload['currency'] ?? $data['currency'] ?? 'NGN'));
                Log::warning('PayScribe DVA webhook: /requery did not return status; honoring cryptographically signed DVA notification', [
                    'account_number' => $dvaAccountNumber,
                    'reference'      => $dvaRef,
                    'amount'         => $totalPaid,
                ]);
            } else {
                Log::warning('PayScribe webhook did not credit: verification failed or not paid', [
                    'reference'    => $reference,
                    'trans_id'     => $transId,
                    'dva_account'  => $dvaAccountNumber,
                    'status_found' => $verification['status_found'] ?? null,
                    'message'      => $verification['message'] ?? null,
                ]);
                return response('ok');
            }

            if ($verifiedCurrency !== 'NGN' || $totalPaid <= 0) {
                return response('ok');
            }

            $verifiedRef     = (string) ($vData['ref'] ?? $vData['reference'] ?? '');
            $verifiedTransId = (string) ($vData['trans_id'] ?? '');
            if (!$dvaAccountNumber && $verifiedRef !== '' && $reference !== '' && $verifiedRef !== $reference && $verifiedRef !== $transId) {
                Log::critical('PayScribe verified reference mismatch', [
                    'webhook_ref'  => $reference,
                    'verified_ref' => $verifiedRef,
                ]);
                return response('Reference mismatch.', 422);
            }
            if ($verifiedTransId !== '' && $transId !== '' && $verifiedTransId !== $transId) {
                Log::critical('PayScribe verified trans_id mismatch', [
                    'webhook_trans_id'  => $transId,
                    'verified_trans_id' => $verifiedTransId,
                ]);
                return response('Reference mismatch.', 422);
            }

            $altRefs = array_values(array_filter([$reference, $transId, $eventId, $verifiedRef, $verifiedTransId]));

            if ($dvaAccountNumber) {
                if ($va) {
                    $chargeConfig = self::calculateFundingCharge($totalPaid, 'dva');
                    $charge       = $chargeConfig['charge'];
                    $creditAmount = max(0.0, $totalPaid - $charge);

                    $dvaIntent = [
                        'user_id' => $va->user_id,
                        'amount'  => $creditAmount,
                        'charge'  => $charge,
                        'total'   => $totalPaid,
                        'gateway' => 'payscribe_dva',
                    ];

                    try {
                        $this->performCredit($dvaRef, $dvaIntent, $altRefs);
                    } catch (\RuntimeException) {
                        Log::info('PayScribe DVA webhook: transaction already processed', ['reference' => $dvaRef]);
                    }
                }
            } elseif ($intent) {
                if ($totalPaid >= (float) $intent['total']) {
                    try {
                        $this->performCredit($reference, $intent, $altRefs);
                    } catch (\RuntimeException) {
                        Log::info('PayScribe webhook: transaction already processed', ['reference' => $reference]);
                    }
                } else {
                    Log::critical('PayScribe verified amount mismatch', [
                        'reference'    => $reference,
                        'intent_total' => $intent['total'],
                        'actual_paid'  => $totalPaid,
                    ]);
                }
            } else {
                $userEmail   = $vData['customer']['email'] ?? $vData['email'] ?? $email;
                $matchedUser = $userEmail ? \App\Models\User::where('email', $userEmail)->first() : $user;

                if ($matchedUser) {
                    $split = $this->computeGatewayCreditSplit($totalPaid);
                    $fallbackIntent = [
                        'user_id' => $matchedUser->id,
                        'amount'  => $split['amount'],
                        'charge'  => $split['charge'],
                        'total'   => $totalPaid,
                        'gateway' => 'payscribe',
                    ];

                    try {
                        $this->performCredit($reference, $fallbackIntent, $altRefs);
                    } catch (\RuntimeException) {
                        Log::info('PayScribe webhook fallback: already processed', ['reference' => $reference]);
                    }
                }
            }
        }

        return response('ok');
    }

    /**
     * VTpass webhook - handle real-time status notifications for VTpass transactions.
     * Verifies authoritative status with VTpass /api/requery before updating or refunding.
     */
    public function vtpassWebhook(Request $request): \Illuminate\Http\JsonResponse
    {
        $payload = $request->all();

        if (AppSetting::get('vtpass_status', '1') === '0') {
            return response()->json(['status' => 'disabled', 'message' => 'VTpass gateway is disabled.'], 403);
        }

        $apiKey    = config('services.vtpass.api_key') ?: AppSetting::get('vtpass_api_key');
        $secretKey = config('services.vtpass.secret_key') ?: AppSetting::get('vtpass_secret_key');
        $baseUrl   = rtrim((string) (config('services.vtpass.base_url') ?: AppSetting::get('vtpass_base_url', 'https://vtpass.com')), '/');

        if (empty($apiKey) || empty($secretKey)) {
            return response()->json(['status' => 'unauthorized', 'message' => 'VTpass credentials are not configured.'], 401);
        }

        // Extract Request ID / Transaction ID from VTpass webhook format
        $requestId = $request->input('requestId')
            ?? $request->input('request_id')
            ?? $request->input('content.transactions.requestId')
            ?? $request->input('content.transactions.transactionId')
            ?? $request->input('code_data.requestId')
            ?? $request->input('data.requestId')
            ?? $request->input('data.request_id')
            ?? null;

        $serviceTxn = $requestId ? ServiceTransaction::where('api_reference', $requestId)
            ->orWhere('reference', $requestId)
            ->first() : null;

        ApiLog::record([
            'user_id'     => $serviceTxn?->user_id,
            'service'     => 'webhook',
            'provider'    => 'vtpass',
            'reference'   => (string) ($requestId ?? 'UNKNOWN'),
            'endpoint'    => route('webhook.vtpass'),
            'method'      => 'POST',
            'payload'     => $payload,
            'response'    => ['status' => $requestId ? 'VTpass webhook received; awaiting requery' : 'Ignored: No request ID in payload'],
            'http_status' => $requestId ? 200 : 400,
            'duration_ms' => 0,
            'success'     => (bool) $requestId,
        ]);

        if (!$requestId) {
            return response()->json(['status' => 'ignored', 'message' => 'No request ID present in payload.'], 400);
        }

        if (!$serviceTxn) {
            return response()->json(['status' => 'ok', 'message' => 'Transaction not found or non-service event logged.']);
        }

        // Always verify authoritative transaction status directly against VTpass /api/requery
        $lookupId  = $serviceTxn->api_reference ?: $serviceTxn->reference;
        $startTime = hrtime(true);
        try {
            $requeryResp = Http::withHeaders([
                'api-key'    => (string) $apiKey,
                'secret-key' => (string) $secretKey,
            ])->timeout(15)->post("{$baseUrl}/api/requery", [
                'request_id' => $lookupId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('VTpass webhook requery error', ['reference' => $lookupId, 'error' => $e->getMessage()]);
            return response()->json(['status' => 'error', 'message' => 'Unable to verify VTpass transaction status.'], 502);
        }
        $durationMs = (int) round((hrtime(true) - $startTime) / 1e6);
        $vJson      = $requeryResp->json() ?? [];
        $vCode      = (string) ($vJson['code'] ?? '');
        $vTxnStatus = strtolower((string) ($vJson['content']['transactions']['status'] ?? ''));

        $isSuccessful = $requeryResp->successful() && ($vCode === '000' || in_array($vTxnStatus, ['delivered', 'successful', 'success'], true));
        $isFailed     = $requeryResp->successful() && (in_array($vCode, ['016', '019', '084', '089', '091'], true) || in_array($vTxnStatus, ['failed', 'cancelled', 'reversed'], true));

        ApiLog::record([
            'user_id'     => $serviceTxn->user_id,
            'service'     => 'webhook_verify',
            'provider'    => 'vtpass',
            'reference'   => $lookupId,
            'endpoint'    => "{$baseUrl}/api/requery",
            'method'      => 'POST',
            'payload'     => ['request_id' => $lookupId],
            'response'    => $vJson ?: ['raw' => $requeryResp->body()],
            'http_status' => $requeryResp->status(),
            'duration_ms' => $durationMs,
            'success'     => $isSuccessful || $isFailed,
        ]);

        if ($isSuccessful) {
            DB::transaction(function () use ($serviceTxn, $payload, $vJson) {
                $lockedTxn = ServiceTransaction::where('id', $serviceTxn->id)->lockForUpdate()->first();
                if ($lockedTxn && $lockedTxn->status === 'pending') {
                    $lockedTxn->update([
                        'status'       => 'success',
                        'api_response' => array_merge($lockedTxn->api_response ?? [], ['webhook' => $payload, 'requery' => $vJson]),
                    ]);
                }
            });

            if ($serviceTxn->fresh()?->status === 'success') {
                $formattedService = match($serviceTxn->service_type) {
                    'epin'  => 'Exam Pin',
                    'cable' => 'Cable TV',
                    default => ucfirst($serviceTxn->service_type),
                };
                try {
                    \App\Services\OneSignalService::sendNotificationToUser(
                        (string) $serviceTxn->user_id,
                        $formattedService . ' Purchase Successful',
                        "Your purchase of {$formattedService} (₦" . number_format((float) $serviceTxn->amount, 2) . ") for {$serviceTxn->recipient} was completed successfully."
                    );
                } catch (\Throwable) {}
            }
        } elseif ($isFailed) {
            $refundedNow = false;
            DB::transaction(function () use ($serviceTxn, $payload, $vJson, &$refundedNow) {
                $lockedTxn = ServiceTransaction::where('id', $serviceTxn->id)->lockForUpdate()->first();
                // Only pending transactions may transition to refunded via webhook — never claw back a delivered order
                if (!$lockedTxn || $lockedTxn->status !== 'pending') {
                    return;
                }

                $lockedTxn->update([
                    'status'       => 'refunded',
                    'api_response' => array_merge($lockedTxn->api_response ?? [], ['webhook' => $payload, 'requery' => $vJson]),
                ]);

                $wallet = Wallet::where('user_id', $lockedTxn->user_id)->lockForUpdate()->first();
                if ($wallet) {
                    $refundRef = 'REF_' . $lockedTxn->reference;
                    if (!WalletTransaction::where('reference', $refundRef)->lockForUpdate()->exists()) {
                        $wallet->credit(
                            (float) $lockedTxn->amount,
                            'Refund for failed ' . ucfirst($lockedTxn->service_type) . ' purchase (' . $lockedTxn->recipient . ')',
                            $refundRef,
                            ['type' => 'refund', 'service_transaction_id' => $lockedTxn->id]
                        );
                        $refundedNow = true;
                    }
                }
            });

            if ($refundedNow) {
                try {
                    \App\Services\OneSignalService::sendNotificationToUser(
                        (string) $serviceTxn->user_id,
                        'Transaction Refunded',
                        "Your failed transaction of ₦" . number_format((float) $serviceTxn->amount, 2) . " for " . $serviceTxn->recipient . " has been refunded to your wallet."
                    );
                } catch (\Throwable) {}
            }
        }

        return response()->json(['status' => 'ok', 'message' => 'VTpass webhook processed.']);
    }

    public function smeplugWebhook(Request $request): \Illuminate\Http\JsonResponse
    {
        if (AppSetting::get('smeplug_status', '1') === '0') {
            return response()->json(['status' => 'disabled', 'message' => 'SME Plug gateway is disabled.'], 403);
        }

        if (empty(\App\Services\SmeplugService::getApiKey())) {
            return response()->json(['status' => 'unauthorized', 'message' => 'SME Plug credentials are not configured.'], 401);
        }

        $payload = $request->all();
        /** @var \App\Services\SmeplugService $service */
        $service = app(\App\Services\SmeplugService::class);
        $result = $service->handleWebhook($payload);

        return response()->json($result);
    }

    // ─── Manual Funding ───────────────────────────────────────────────────────

    public function submitManual(Request $request): RedirectResponse
    {
        $request->validate([
            'amount'          => ['required', 'numeric', 'min:500', 'max:1000000'],
            'bank_reference'  => ['required', 'string', 'max:100'],
            'proof_image'     => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:3072'], // 3 MB
        ]);

        $path = $request->file('proof_image')->store('funding-proofs', 'public');

        FundingRequest::create([
            'user_id'        => auth()->id(),
            'amount'         => $request->amount,
            'bank_reference' => $request->bank_reference,
            'proof_image'    => $path,
            'status'         => 'pending',
        ]);

        return back()->with('success', 'Your funding request has been submitted and is awaiting admin approval.');
    }

    // ─── Coupon Funding ───────────────────────────────────────────────────────

    public function redeemCoupon(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:50'],
        ]);

        $user   = auth()->user();
        $code   = strtoupper(trim($request->code));
        $reference = 'CPN' . strtoupper(Str::random(12));
        $couponAmount = 0.0;
        $couponCode = '';

        try {
            DB::transaction(function () use ($user, $code, $reference, &$couponAmount, &$couponCode) {
                // Fetch the coupon and lock it for update to prevent concurrent double-redemptions
                $coupon = Coupon::where('code', $code)->lockForUpdate()->first();

                if (!$coupon || !$coupon->isUsable()) {
                    throw new \Exception('This coupon is invalid, expired, or has been fully used.');
                }

                if ($coupon->hasBeenUsedBy($user->id)) {
                    throw new \Exception('You have already redeemed this coupon.');
                }

                $couponAmount = (float) $coupon->amount;
                $couponCode = $coupon->code;

                $user->wallet->credit(
                    $couponAmount,
                    "Coupon redemption: {$couponCode}",
                    $reference,
                    ['source' => 'coupon', 'coupon_id' => $coupon->id]
                );

                $coupon->increment('uses_count');

                CouponRedemption::create([
                    'coupon_id'                    => $coupon->id,
                    'user_id'                      => $user->id,
                    'wallet_transaction_reference' => $reference,
                ]);
            });
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $newBalance = $user->wallet()->value('balance');

        return response()->json([
            'success' => true,
            'message' => '₦' . number_format($couponAmount, 2) . ' has been added to your wallet.',
            'balance' => '₦' . number_format((float) $newBalance, 2),
        ]);
    }
}
