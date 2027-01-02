<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MonnifyService
{
    private static function getBaseUrl(): string
    {
        $mode = strtolower(trim((string) AppSetting::get('monnify_mode', 'sandbox')));
        return in_array($mode, ['production', 'live'], true)
            ? 'https://api.monnify.com'
            : 'https://sandbox.monnify.com';
    }

    /**
     * Get bearer authentication token from Monnify.
     */
    public static function getAccessToken(): ?string
    {
        $apiKey    = trim((string) AppSetting::get('monnify_api_key'));
        $secretKey = trim((string) AppSetting::get('monnify_secret_key'));

        if (!$apiKey || !$secretKey) {
            Log::warning('Monnify API Key or Secret Key not configured.');
            return null;
        }

        $url = self::getBaseUrl() . '/api/v1/auth/login';

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Basic ' . base64_encode($apiKey . ':' . $secretKey),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ])->timeout(15)->post($url);

            if ($response->successful() && $response->json('requestSuccessful') === true) {
                return $response->json('responseBody.accessToken');
            }

            Log::error('Monnify authentication failed', [
                'status'   => $response->status(),
                'response' => $response->json(),
            ]);
            return null;
        } catch (\Exception $e) {
            Log::error('Monnify authentication exception', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Reserve accounts (DVA) for a user.
     */
    public static function generateReservedAccounts(\App\Models\User $user, $bvn): array
    {
        $accessToken = self::getAccessToken();
        if (!$accessToken) {
            throw new \Exception('Could not authenticate with Monnify.');
        }

        $contractCode = AppSetting::get('monnify_contract_no');
        if (!$contractCode) {
            throw new \Exception('Monnify Contract Code/Number is not configured.');
        }

        $url = self::getBaseUrl() . '/api/v1/bank-transfer/reserved-accounts';

        $payload = [
            'accountReference'     => 'DVA_MONNIFY_' . $user->id . '_' . time(),
            'accountName'          => $user->name,
            'currencyCode'         => 'NGN',
            'contractCode'         => $contractCode,
            'customerEmail'        => $user->email,
            'customerName'         => $user->name,
            'bvn'                  => $bvn,
            'getAllAvailableBanks' => true
        ];

        $start = hrtime(true);
        try {
            $response = Http::withToken($accessToken)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Accept'        => 'application/json',
                ])
                ->timeout(20)
                ->post($url, $payload);

            $duration = (int) ((hrtime(true) - $start) / 1e6);
            $success  = $response->successful() && $response->json('requestSuccessful') === true;

            \App\Models\ApiLog::record([
                'user_id'     => $user->id,
                'service'     => 'dva_generate',
                'provider'    => 'monnify',
                'reference'   => $payload['accountReference'],
                'endpoint'    => $url,
                'method'      => 'POST',
                'payload'     => $payload,
                'response'    => $response->json(),
                'http_status' => $response->status(),
                'duration_ms' => $duration,
                'success'     => $success,
            ]);

            if ($success) {
                return $response->json('responseBody');
            }

            $message = $response->json('responseMessage') ?? 'Request failed';
            throw new \Exception('Monnify: ' . $message);
        } catch (\Exception $e) {
            Log::error('Monnify Reserved Accounts generation exception', [
                'user_id' => $user->id,
                'error'   => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Verify a Monnify transaction directly against Monnify's API.
     *
     * @return array{success:bool, paid:bool, amount:float, currency:string, transaction_reference:?string, payment_reference:?string, customer_email:?string, message:string, data:array}
     */
    public static function verifyTransaction(?string $transactionReference = null, ?string $paymentReference = null): array
    {
        $accessToken = self::getAccessToken();
        if (!$accessToken) {
            return [
                'success'               => false,
                'paid'                  => false,
                'amount'                => 0.0,
                'currency'              => 'NGN',
                'transaction_reference' => $transactionReference,
                'payment_reference'     => $paymentReference,
                'customer_email'        => null,
                'message'               => 'Could not authenticate with Monnify.',
                'data'                  => [],
            ];
        }

        $baseUrl = self::getBaseUrl();
        $url     = !empty($transactionReference)
            ? $baseUrl . '/api/v2/transactions/' . urlencode($transactionReference)
            : $baseUrl . '/api/v2/transactions/find-by-ref?paymentReference=' . urlencode((string) $paymentReference);

        $start = hrtime(true);
        try {
            $response = Http::withToken($accessToken)->acceptJson()->timeout(15)->get($url);

            // Some Monnify/web-server edges reject pipe characters (%7C) inside the URL path; retry with query-string lookup
            if (!$response->successful() && !empty($transactionReference)) {
                $fallbackUrl = $baseUrl . '/api/v2/merchant/transactions/query?transactionReference=' . urlencode($transactionReference);
                $fallbackResp = Http::withToken($accessToken)->acceptJson()->timeout(15)->get($fallbackUrl);
                if ($fallbackResp->successful() || $fallbackResp->status() < $response->status()) {
                    $response = $fallbackResp;
                    $url      = $fallbackUrl;
                }
            }

            $durationMs = (int) ((hrtime(true) - $start) / 1e6);
            $body       = $response->json() ?? [];
            $respBody   = $body['responseBody'] ?? [];

            $paymentStatus = strtoupper((string) ($respBody['paymentStatus'] ?? $respBody['paymentResult'] ?? ''));
            $currency      = strtoupper((string) ($respBody['currencyCode'] ?? 'NGN'));
            $amountPaid    = (float) ($respBody['amountPaid'] ?? $respBody['amount'] ?? 0);
            $isPaid        = $response->successful()
                && ($body['requestSuccessful'] ?? false) === true
                && in_array($paymentStatus, ['PAID', 'SUCCESSFUL'], true);

            \App\Models\ApiLog::record([
                'user_id'     => auth()->id(),
                'service'     => 'funding_verify',
                'provider'    => 'monnify',
                'reference'   => $transactionReference ?: (string) $paymentReference,
                'endpoint'    => $url,
                'method'      => 'GET',
                'payload'     => ['transactionReference' => $transactionReference, 'paymentReference' => $paymentReference],
                'response'    => $body,
                'http_status' => $response->status(),
                'duration_ms' => $durationMs,
                'success'     => $isPaid,
            ]);

            return [
                'success'               => $isPaid,
                'paid'                  => $isPaid,
                'amount'                => $amountPaid,
                'currency'              => $currency,
                'transaction_reference' => $respBody['transactionReference'] ?? null,
                'payment_reference'     => $respBody['paymentReference'] ?? null,
                'customer_email'        => $respBody['customer']['email'] ?? null,
                'message'               => $body['responseMessage'] ?? ($isPaid ? 'Verified' : 'Not paid'),
                'data'                  => is_array($respBody) ? $respBody : [],
            ];
        } catch (\Throwable $e) {
            Log::error('Monnify verification exception', ['error' => $e->getMessage()]);
            return [
                'success'               => false,
                'paid'                  => false,
                'amount'                => 0.0,
                'currency'              => 'NGN',
                'transaction_reference' => $transactionReference,
                'payment_reference'     => $paymentReference,
                'customer_email'        => null,
                'message'               => $e->getMessage(),
                'data'                  => [],
            ];
        }
    }
}
