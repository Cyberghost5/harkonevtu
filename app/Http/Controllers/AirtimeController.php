<?php

namespace App\Http\Controllers;

use App\Models\ApiLog;
use App\Models\AppSetting;
use App\Models\NetworkAirtime;
use App\Models\ServiceTransaction;
use App\Models\Wallet;
use App\Services\ProviderAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AirtimeController extends Controller
{
    public function index(): mixed
    {
        if (AppSetting::get('service_airtime', '1') !== '1') {
            return redirect()->route('dashboard')->with('error', 'Airtime service is temporarily unavailable.');
        }

        $user     = auth()->user();
        $networks = NetworkAirtime::active()->get();
        $history  = ServiceTransaction::where('user_id', $user->id)
            ->where('service_type', 'airtime')
            ->latest()
            ->paginate(10);

        $discounts = $this->getNetworkDiscounts($user);

        $beneficiaries = \App\Models\Beneficiary::where('user_id', $user->id)
            ->whereIn('service_type', ['airtime', 'all'])
            ->latest()
            ->get();

        $savedPhones = $beneficiaries->pluck('phone')->toArray();

        $recentRecipients = ServiceTransaction::where('user_id', $user->id)
            ->where('service_type', 'airtime')
            ->where('status', 'success')
            ->when(!empty($savedPhones), fn ($q) => $q->whereNotIn('recipient', $savedPhones))
            ->select('id', 'recipient', 'provider')
            ->latest('id')
            ->take(25)
            ->get()
            ->unique('recipient')
            ->take(8)
            ->values();

        return view('services.airtime', compact('user', 'history', 'networks', 'discounts', 'beneficiaries', 'recentRecipients'));
    }

    public function purchase(Request $request): JsonResponse
    {
        // Check service is enabled
        if (AppSetting::get('service_airtime', '1') !== '1') {
            return response()->json(['success' => false, 'message' => 'Airtime service is temporarily unavailable.'], 503);
        }

        $validNetworkKeys = NetworkAirtime::where('enabled', true)->pluck('network_key')->implode(',');

        $request->validate([
            'network'          => ['required', 'string', 'in:' . $validNetworkKeys],
            'phone'            => ['required', 'string', 'regex:/^(0|\+234)[789][01]\d{8}$/'],
            'amount'           => ['required', 'numeric', 'min:1', 'max:50000'],
            'transaction_pin'  => ['required', 'digits:4'],
            'save_beneficiary' => ['nullable', 'boolean'],
            'beneficiary_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = auth()->user();

        // ── 0. Verify transaction PIN ────────────────────────────────────────
        if (!$user->verifyPin($request->transaction_pin)) {
            return response()->json([
                'success'   => false,
                'message'   => 'Incorrect transaction PIN. Please try again.',
                'pin_error' => true,
            ], 422);
        }

        $networkKey = $request->network;
        $network    = NetworkAirtime::where('network_key', $networkKey)->where('enabled', true)->firstOrFail();
        $phone      = preg_replace('/^\+234/', '0', $request->phone);
        $amount     = (float) $request->amount;                      // face value sent to API
        $finalAmount = $this->calculateFinalAmount($amount, $networkKey, $user); // wallet debit

        // ── 1. Daily spending limit ──────────────────────────────────────────
        $dailyLimit = (float) AppSetting::get('airtime_daily_limit', 100000);
        $todaySpent = ServiceTransaction::where('user_id', $user->id)
            ->where('service_type', 'airtime')
            ->whereIn('status', ['success'])
            ->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()])
            ->sum('amount');

        if (($todaySpent + $finalAmount) > $dailyLimit) {
            return response()->json([
                'success' => false,
                'message' => 'Daily airtime spending limit of ₦' . number_format($dailyLimit, 0) . ' reached. Try again tomorrow.',
            ], 422);
        }

        // ── 2. Wallet balance check ──────────────────────────────────────────
        $wallet = $user->wallet;
        if (!$wallet || !$wallet->hasSufficientBalance($finalAmount)) {
            return response()->json([
                'success' => false,
                'message' => 'Insufficient wallet balance. Please fund your wallet.',
            ], 422);
        }

        // ── 3. Debit wallet ──────────────────────────────────────────────────
        $reference = 'AIR' . date('YmdHis') . Str::upper(Str::random(10));
        $walletTx  = null;

        try {
            $walletTx = DB::transaction(function () use ($user, $finalAmount, $networkKey, $phone, $reference, $network) {
                $wallet = \App\Models\Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
                if (!$wallet->hasSufficientBalance($finalAmount)) {
                    throw new \Exception('Insufficient wallet balance. Please fund your wallet.');
                }
                return $wallet->debit(
                    $finalAmount,
                    $network->name . ' Airtime - ' . $phone,
                    $reference,
                    ['service' => 'airtime', 'network' => $networkKey, 'phone' => $phone]
                );
            });
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        // ── 4. Call active API ───────────────────────────────────────────────
        $api = AppSetting::get('airtime_net_' . $networkKey);
        if (empty($api) || in_array($api, ['Enable', 'Disable'])) {
            $api = AppSetting::get('airtime_api', 'vtpass');
        }

        if ($api === 'mtn_ers' && $networkKey !== 'mtn') {
            $api = 'vtpass';
        }

        if ($api === 'glo_ers' && $networkKey !== 'glo') {
            $api = 'vtpass';
        }

        if ($api === 'nine_mobile_evc' && $networkKey !== 'etisalat') {
            $api = 'vtpass';
        }

        ['success' => $apiSuccess, 'reference' => $apiRef, 'response' => $apiResponse]
            = $this->callAirtimeApi($network, $amount, $phone, $reference, $api);

        // ── 5. Refund on failure - do NOT record failed transactions ─────────
        if (!$apiSuccess) {
            try {
                DB::transaction(function () use ($user, $finalAmount, $reference, $network, $phone) {
                    $wallet = \App\Models\Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
                    $wallet->credit(
                        $finalAmount,
                        'Refund: ' . $network->name . ' Airtime failed - ' . $phone,
                        'REFUND_' . $reference,
                        ['type' => 'refund', 'original_reference' => $reference]
                    );
                });
            } catch (\Exception $e) {
                Log::critical('Airtime refund failed', [
                    'user_id'   => $user->id,
                    'reference' => $reference,
                    'error'     => $e->getMessage(),
                ]);
            }

            $rawMsg = $apiResponse['message'] ?? 'Airtime delivery failed.';
            $friendlyMsg = ProviderAlertService::processFailure($rawMsg, [
                'service'   => 'Airtime (' . $network->name . ')',
                'provider'  => $api,
                'amount'    => $finalAmount,
                'user'      => $user,
                'recipient' => $phone,
                'reference' => $reference,
            ], true);

            return response()->json([
                'success'  => false,
                'refunded' => true,
                'message'  => $friendlyMsg,
            ], 422);
        }

        // ── 6. Record successful transaction only ────────────────────────────
        ServiceTransaction::create([
            'user_id'               => $user->id,
            'wallet_transaction_id' => $walletTx->id,
            'service_type'          => 'airtime',
            'provider'              => $networkKey,
            'recipient'             => $phone,
            'amount'                => $finalAmount,
            'status'                => 'success',
            'reference'             => $reference,
            'api_reference'         => $apiRef,
            'api_response'          => array_merge(is_array($apiResponse) ? $apiResponse : ['raw' => $apiResponse], ['api_provider' => $api]),
        ]);

        if ($request->boolean('save_beneficiary')) {
            try {
                \App\Models\Beneficiary::updateOrCreate(
                    [
                        'user_id'      => $user->id,
                        'service_type' => 'airtime',
                        'phone'        => $phone,
                    ],
                    [
                        'network' => $networkKey,
                        'name'    => $request->input('beneficiary_name') ?: null,
                    ]
                );
            } catch (\Exception $e) {
                Log::warning('Failed to save airtime beneficiary: ' . $e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'message' => '₦' . number_format($amount, 0) . ' ' . $network->name . ' airtime sent to ' . $phone . ' successfully.',
            'balance' => '₦' . number_format((float) $wallet->fresh()->balance, 2),
            'reference' => $reference,
        ]);
    }

    // ─── Pricing Helpers ──────────────────────────────────────────────────────

    private function getNetworkDiscounts(\App\Models\User $user): array
    {
        $isAgent = $user->isAgent();
        $prefix  = $isAgent ? 'airtime_agent_off_percentage_' : 'airtime_off_percentage_';

        $keys = NetworkAirtime::all()
            ->map(fn ($n) => $prefix . $n->network_key)
            ->toArray();

        $raw = AppSetting::getMany($keys);

        // Re-key to network_key → discount value
        $result = [];
        foreach ($raw as $key => $value) {
            $networkKey = str_replace($prefix, '', $key);
            $result[$networkKey] = (float) $value;
        }

        return $result;
    }

    private function calculateFinalAmount(float $amount, string $networkKey, \App\Models\User $user): float
    {
        $isAgent    = $user->isAgent();
        $prefix     = $isAgent ? 'airtime_agent_off_percentage_' : 'airtime_off_percentage_';
        $offPercent = (float) AppSetting::get($prefix . $networkKey, 0);

        return round($amount * (100 - $offPercent) / 100, 2);
    }

    // ─── API Dispatcher ───────────────────────────────────────────────────────

    private function callAirtimeApi(NetworkAirtime $network, float $amount, string $phone, string $reference, ?string $api = null): array
    {
        $networkKey = $network->network_key;
        
        if (empty($api)) {
            $api = AppSetting::get('airtime_net_' . $networkKey);
            if (empty($api) || in_array($api, ['Enable', 'Disable'])) {
                $api = AppSetting::get('airtime_api', 'vtpass');
            }

            // mtn_ers is MTN-specific. Fallback to vtpass for other networks.
            if ($api === 'mtn_ers' && $networkKey !== 'mtn') {
                $api = 'vtpass';
            }

            // glo_ers is Glo-specific. Fallback to vtpass for other networks.
            if ($api === 'glo_ers' && $networkKey !== 'glo') {
                $api = 'vtpass';
            }

            // nine_mobile_evc is 9mobile-specific. Fallback to vtpass for other networks.
            if ($api === 'nine_mobile_evc' && $networkKey !== 'etisalat') {
                $api = 'vtpass';
            }
        }

        return match ($api) {
            'clubkonnect'    => $this->callClubkonnect($network, $amount, $phone, $reference),
            'autopilot'      => $this->callAutopilot($network, $amount, $phone, $reference),
            'legitdataway'   => $this->callLegitdataway($network, $amount, $phone, $reference),
            'merrybills'     => $this->callMerrybills($network, $amount, $phone, $reference),
            'payscribe'      => $this->callPayscribe($network, $amount, $phone, $reference),
            'smeplug'        => $this->callSmeplug($network, $amount, $phone, $reference),
            'mtn_ers'        => $this->callMtnErs($network, $amount, $phone, $reference),
            'glo_ers'        => $this->callGloErs($network, $amount, $phone, $reference),
            'nine_mobile_evc'=> $this->callNineMobileEvc($network, $amount, $phone, $reference),
            default          => $this->callVtpass($network, $amount, $phone, $reference),
        };
    }

    // ─── 9Mobile EVC (SOAP) ────────────────────────────────────────────────────
    
    private function callNineMobileEvc(NetworkAirtime $network, float $amount, string $phone, string $reference): array
    {
        $evcService = app(\App\Services\NineMobileEvcSoapService::class);
        $result = $evcService->vendAirtime($phone, $amount, $reference);

        $success = $result['success'] ?? false;
        $data = $result['response'] ?? ['message' => $result['message'] ?? 'Failed to communicate with 9Mobile EVC SOAP Gateway'];
        $apiRef = $result['reference'] ?? $reference;

        return ['success' => $success, 'reference' => $apiRef, 'response' => $data];
    }

    // ─── Glo ERS (SOAP) ────────────────────────────────────────────────────────
    
    private function callGloErs(NetworkAirtime $network, float $amount, string $phone, string $reference): array
    {
        $ersService = app(\App\Services\GloErsSoapService::class);
        $result = $ersService->vendAirtime($phone, $amount, $reference);

        $success = $result['success'];
        $data = $result['response'] ?? ['message' => $result['message'] ?? 'Failed to communicate with Glo ERS SOAP Gateway'];
        $apiRef = $result['reference'] ?? $reference;

        return ['success' => $success, 'reference' => $apiRef, 'response' => $data];
    }

    // ─── MTN ERS (SOAP) ────────────────────────────────────────────────────────
    
    private function callMtnErs(NetworkAirtime $network, float $amount, string $phone, string $reference): array
    {
        $start = hrtime(true);
        $ersService = app(\App\Services\MtnErsSoapService::class);

        $formattedPhone = $phone;
        // if (str_starts_with($phone, '0')) {
        //     $formattedPhone = '234' . substr($phone, 1);
        // } elseif (str_starts_with($phone, '+')) {
        //     $formattedPhone = substr($phone, 1);
        // }

        $result = $ersService->vend($formattedPhone, $amount, 1);

        $success = $result['status'];
        $data = $result['data'] ?? ['message' => $result['message']];
        $apiRef = $data['txRefId'] ?? $reference;

        return ['success' => $success, 'reference' => $apiRef, 'response' => $data];
    }

    // ─── VTpass ───────────────────────────────────────────────────────────────

    private function callVtpass(NetworkAirtime $network, float $amount, string $phone, string $reference): array
    {
        $vtpassRef  = date('YmdHis') . Str::upper(Str::random(6));
        $endpoint   = config('services.vtpass.base_url') . '/api/pay';
        $payload    = [
            'request_id' => $vtpassRef,
            'serviceID'  => $network->vtpass_id,
            'amount'     => $amount,
            'phone'      => $phone,
        ];
        $data        = [];
        $httpStatus  = null;
        $success     = false;
        $apiRef      = $vtpassRef;

        $requestHeaders = [
            'api-key'    => config('services.vtpass.api_key'),
            'secret-key' => config('services.vtpass.secret_key'),
        ];
        $responseHeaders = null;
        $start = hrtime(true);
        try {
            $response   = Http::withHeaders($requestHeaders)->timeout(30)->post($endpoint, $payload);
            $httpStatus      = $response->status();
            $responseHeaders = $response->headers();
            $raw        = $response->json();
            $data       = is_array($raw) ? $raw : ['message' => is_string($raw) ? $raw : 'Unknown VTpass response'];
            $code       = $data['code'] ?? '';
            $apiRef     = $data['content']['transactions']['transactionId'] ?? $data['requestId'] ?? $vtpassRef;
            $success    = in_array($code, ['000', '099']);
        } catch (\Exception $e) {
            $data = ['error' => $e->getMessage(), 'message' => $e->getMessage()];
            Log::error('VTpass request failed', ['reference' => $reference, 'error' => $e->getMessage()]);
        } finally {
            $duration = (int) ((hrtime(true) - $start) / 1e6);
            ApiLog::record([
                'user_id'     => auth()->id(),
                'service'          => 'airtime',
                'provider'         => 'vtpass',
                'reference'        => $reference,
                'endpoint'         => $endpoint,
                'method'           => 'POST',
                'payload'          => $payload,
                'request_headers'  => $requestHeaders,
                'response'         => $data,
                'http_status'      => $httpStatus,
                'response_headers' => $responseHeaders,
                'duration_ms'      => $duration,
                'success'          => $success,
            ]);
        }

        return ['success' => $success, 'reference' => $apiRef, 'response' => $data];
    }

    // ─── Clubkonnect ──────────────────────────────────────────────────────────

    private function callClubkonnect(NetworkAirtime $network, float $amount, string $phone, string $reference): array
    {
        $endpoint   = 'https://www.nellobytesystems.com/APIAirtimeV1.asp';
        $payload    = [
            'UserID'        => config('services.clubkonnect.user_id'),
            'APIKey'        => config('services.clubkonnect.api_key'),
            'MobileNetwork' => $network->clubkonnect_id,
            'Amount'        => (int) $amount,
            'MobileNumber'  => $phone,
            'RequestID'     => $reference,
        ];
        $data       = [];
        $httpStatus = null;
        $success    = false;
        $apiRef     = $reference;

        $requestHeaders  = [];
        $responseHeaders = null;
        $start = hrtime(true);
        try {
            $response        = Http::timeout(30)->get($endpoint, $payload);
            $httpStatus      = $response->status();
            $responseHeaders = $response->headers();
            $data       = $response->json() ?? [];
            $status     = $data['status'] ?? '';
            $apiRef     = $data['orderid'] ?? $reference;
            $success    = in_array($status, ['ORDER_RECEIVED', 'ORDER_COMPLETED']);
            if (!$success) {
                $data['message'] = $data['statusremark'] ?? $data['orderremark'] ?? 'Transaction failed.';
            }
        } catch (\Exception $e) {
            $data = ['error' => $e->getMessage(), 'message' => $e->getMessage()];
            Log::error('Clubkonnect request failed', ['reference' => $reference, 'error' => $e->getMessage()]);
        } finally {
            $duration = (int) ((hrtime(true) - $start) / 1e6);
            ApiLog::record([
                'user_id'     => auth()->id(),
                'service'          => 'airtime',
                'provider'         => 'clubkonnect',
                'reference'        => $reference,
                'endpoint'         => $endpoint,
                'method'           => 'GET',
                'payload'          => $payload,
                'request_headers'  => $requestHeaders,
                'response'         => $data,
                'http_status'      => $httpStatus,
                'response_headers' => $responseHeaders,
                'duration_ms'      => $duration,
                'success'          => $success,
            ]);
        }

        return ['success' => $success, 'reference' => $apiRef, 'response' => $data];
    }

    // ─── Autopilot ────────────────────────────────────────────────────────────

    private function callAutopilot(NetworkAirtime $network, float $amount, string $phone, string $reference): array
    {
        $endpoint   = config('services.autopilot.base_url') . '/airtime';
        $payload    = [
            'networkId' => (string) $network->id,
            'amount' => (string) $amount,
            'phone' => $phone,
            'airtimeType' => 'VTU',
            // 'airtimeType' => 'SNS',
            'reference' => $reference,
        ];
        $data       = [];
        $httpStatus = null;
        $success    = false;
        $apiRef     = $reference;

        $requestHeaders = [
            'Authorization' => 'Bearer ' . config('services.autopilot.api_key'),
            'Content-Type'  => 'application/json',
        ];
        $responseHeaders = null;
        $start = hrtime(true);
        try {
            $response   = Http::withHeaders($requestHeaders)->timeout(30)->post($endpoint, $payload);
            $httpStatus      = $response->status();
            $responseHeaders = $response->headers();
            $data       = $response->json() ?? [];
            $success    = ($data['status'] ?? false) === true && ($data['code'] ?? 0) === 200;
            $apiRef     = $data['data']['reference'] ?? $reference;
            if (!$success) {
                $data['message'] = $data['data']['message'] ?? 'Transaction failed.';
            }
        } catch (\Exception $e) {
            $data = ['error' => $e->getMessage(), 'message' => $e->getMessage()];
            Log::error('Autopilot request failed', ['reference' => $reference, 'error' => $e->getMessage()]);
        } finally {
            $duration = (int) ((hrtime(true) - $start) / 1e6);
            ApiLog::record([
                'user_id'     => auth()->id(),
                'service'          => 'airtime',
                'provider'         => 'autopilot',
                'reference'        => $reference,
                'endpoint'         => $endpoint,
                'method'           => 'POST',
                'payload'          => $payload,
                'request_headers'  => $requestHeaders,
                'response'         => $data,
                'http_status'      => $httpStatus,
                'response_headers' => $responseHeaders,
                'duration_ms'      => $duration,
                'success'          => $success,
            ]);
        }

        return ['success' => $success, 'reference' => $apiRef, 'response' => $data];
    }

    // ─── Payscribe ─────────────────────────────────────────────────────────

    private function callPayscribe(NetworkAirtime $network, float $amount, string $phone, string $reference): array
    {
        $apiKey = \App\Services\PayscribePaymentService::getApiKey();
        if (!$apiKey) {
            return [
                'success'   => false,
                'reference' => $reference,
                'response'  => ['message' => 'Payscribe API key is not configured. Please enter your Public Key / API Token in Admin Settings -> API Keys.'],
            ];
        }

        $endpoint = rtrim(config('services.payscribe.base_url', 'https://api.payscribe.ng/api/v1'), '/') . '/airtime';
        $payload  = [
            'network'   => $network->idForApi('payscribe'),
            'amount'    => (int) $amount,
            'recipient' => $phone,
            'ref'       => $reference,
        ];
        $data       = [];
        $httpStatus = null;
        $success    = false;
        $apiRef     = $reference;

        $requestHeaders = [
            'Authorization' => 'Bearer ' . $apiKey,
            'Accept'        => 'application/json',
            'Content-Type'  => 'application/json',
        ];
        $responseHeaders = null;
        $start = hrtime(true);
        try {
            $response        = Http::withHeaders($requestHeaders)->timeout(30)->post($endpoint, $payload);
            $httpStatus      = $response->status();
            $responseHeaders = $response->headers();
            $data            = $response->json() ?? [];
            $rawStatus       = $data['status'] ?? null;
            $success         = $response->successful() && (
                $rawStatus === true ||
                $rawStatus === 'true' ||
                $rawStatus === 'success' ||
                $rawStatus === 'process' ||
                (($data['message']['status'] ?? null) === 'success')
            );
            $apiRef          = $data['details']['transid']
                ?? $data['details']['transaction_id']
                ?? $data['message']['details']['transid']
                ?? $data['message']['transaction_id']
                ?? $data['transaction_id']
                ?? $data['transid']
                ?? $reference;

            if (!$success) {
                if (is_array($data['message'] ?? null)) {
                    $errMsg = $data['message']['description']
                        ?? $data['message']['message']
                        ?? $data['description']
                        ?? 'Payscribe transaction failed.';
                } else {
                    $errMsg = $data['description']
                        ?? $data['message']
                        ?? 'Payscribe transaction failed.';
                }
                $data['message'] = $errMsg;
            }
        } catch (\Exception $e) {
            $data = ['error' => $e->getMessage(), 'message' => 'Unable to connect to Payscribe service provider.'];
            Log::error('Payscribe request failed', ['reference' => $reference, 'error' => $e->getMessage()]);
        } finally {
            $duration = (int) ((hrtime(true) - $start) / 1e6);
            $loggedHeaders = $requestHeaders;
            $loggedHeaders['Authorization'] = 'Bearer ***';
            ApiLog::record([
                'user_id'          => auth()->id(),
                'service'          => 'airtime',
                'provider'         => 'payscribe',
                'reference'        => $reference,
                'endpoint'         => $endpoint,
                'method'           => 'POST',
                'payload'          => $payload,
                'request_headers'  => $loggedHeaders,
                'response'         => $data,
                'http_status'      => $httpStatus,
                'response_headers' => $responseHeaders,
                'duration_ms'      => $duration,
                'success'          => $success,
            ]);
        }

        return ['success' => $success, 'reference' => $apiRef, 'response' => $data];
    }

    // ─── SME Plug ──────────────────────────────────────────────────────────────

    private function callSmeplug(NetworkAirtime $network, float $amount, string $phone, string $reference): array
    {
        /** @var \App\Services\SmeplugService $service */
        $service = app(\App\Services\SmeplugService::class);
        return $service->purchaseAirtime($network->network_key, $amount, $phone, $reference);
    }

    // ─── Legitdataway ────────────────────────────────────────────────────────────

    private function callLegitdataway(NetworkAirtime $network, float $amount, string $phone, string $reference): array
    {
        $endpoint   = config('services.legitdataway.base_url') . '/topup';
        $payload    = [
            'network' => $network->legitdataway_id,
            'phone' => $phone,
            'plan_type' => 'VTU',
            'amount' => (int) $amount,
            'bypass' => true,
            'request-id' => $reference,
        ];
        $data       = [];
        $httpStatus = null;
        $success    = false;
        $apiRef     = $reference;

        $requestHeaders = [
            'Authorization' => 'Token ' . config('services.legitdataway.token'),
            'Content-Type'  => 'application/json',
        ];
        $responseHeaders = null;
        $start = hrtime(true);
        try {
            $response   = Http::withHeaders($requestHeaders)->timeout(30)->post($endpoint, $payload);
            $httpStatus      = $response->status();
            $responseHeaders = $response->headers();
            $data       = $response->json() ?? [];
            $status     = $data['status'] ?? '';
            // 'process' means queued - treat as success (wallet already debited)
            $success    = in_array($status, ['success', 'process'], true);
            if (!$success) {
                $data['message'] = $data['message'] ?? 'Legitdataway transaction failed.';
            }
        } catch (\Exception $e) {
            $data = ['error' => $e->getMessage(), 'message' => $e->getMessage()];
            Log::error('Legitdataway request failed', ['reference' => $reference, 'error' => $e->getMessage()]);
        } finally {
            $duration = (int) ((hrtime(true) - $start) / 1e6);
            ApiLog::record([
                'user_id'     => auth()->id(),
                'service'          => 'airtime',
                'provider'         => 'legitdataway',
                'reference'        => $reference,
                'endpoint'         => $endpoint,
                'method'           => 'POST',
                'payload'          => $payload,
                'request_headers'  => $requestHeaders,
                'response'         => $data,
                'http_status'      => $httpStatus,
                'response_headers' => $responseHeaders,
                'duration_ms'      => $duration,
                'success'          => $success,
            ]);
        }

        return ['success' => $success, 'reference' => $apiRef, 'response' => $data];
    }

    // ─── Merrybills ───────────────────────────────────────────────────────────

    private function callMerrybills(NetworkAirtime $network, float $amount, string $phone, string $reference): array
    {
        $endpoint   = config('services.merrybills.base_url') . '/airtime';
        $payload    = [
            'request_id' => $reference,
            'phone'      => $phone,
            'product_id' => $network->merrybills_id,
            'amount'     => $amount,
            'pin'        => config('services.merrybills.pin'),
        ];
        $data       = [];
        $httpStatus = null;
        $success    = false;
        $apiRef     = $reference;

        $requestHeaders = [
            'Authorization' => 'Bearer ' . config('services.merrybills.token'),
            'Accept'        => 'application/json',
            'Content-Type'  => 'application/json',
        ];
        $responseHeaders = null;
        $start = hrtime(true);
        try {
            $response   = Http::withHeaders($requestHeaders)->timeout(30)->post($endpoint, $payload);
            $httpStatus      = $response->status();
            $responseHeaders = $response->headers();
            $data       = $response->json() ?? [];
            $success    = ($data['status'] ?? '') === 'success' || ($data['Status'] ?? '') === '200';
            $apiRef     = $data['reference'] ?? $data['transid'] ?? $reference;
            if (!$success) {
                $data['message'] = $data['message'] ?? $data['Message'] ?? 'Transaction failed.';
            }
        } catch (\Exception $e) {
            $data = ['error' => $e->getMessage(), 'message' => $e->getMessage()];
            Log::error('Merrybills request failed', ['reference' => $reference, 'error' => $e->getMessage()]);
        } finally {
            $duration = (int) ((hrtime(true) - $start) / 1e6);
            ApiLog::record([
                'user_id'     => auth()->id(),
                'service'          => 'airtime',
                'provider'         => 'merrybills',
                'reference'        => $reference,
                'endpoint'         => $endpoint,
                'method'           => 'POST',
                'payload'          => $payload,
                'request_headers'  => $requestHeaders,
                'response'         => $data,
                'http_status'      => $httpStatus,
                'response_headers' => $responseHeaders,
                'duration_ms'      => $duration,
                'success'          => $success,
            ]);
        }

        return ['success' => $success, 'reference' => $apiRef, 'response' => $data];
    }
}
