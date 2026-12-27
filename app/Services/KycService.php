<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\User;
use App\Rules\ValidBvn;

class KycService
{
    protected QoreIDService $qoreIDService;
    protected PayscribeKycService $payscribeKycService;

    public function __construct(
        QoreIDService $qoreIDService,
        PayscribeKycService $payscribeKycService
    ) {
        $this->qoreIDService = $qoreIDService;
        $this->payscribeKycService = $payscribeKycService;
    }

    /**
     * Get the currently active KYC verification provider.
     */
    public function getActiveProvider(): string
    {
        return AppSetting::get('kyc_provider', 'qoreid');
    }

    /**
     * Determine whether the currently active KYC provider has API credentials configured.
     */
    public function isConfiguredForActiveProvider(): bool
    {
        return $this->getActiveProvider() === 'payscribe'
            ? $this->payscribeKycService->isConfigured()
            : $this->qoreIDService->isConfigured();
    }

    /**
     * Verify user identity (BVN / NIN) using the active provider.
     * Never falls back to simulated approval when provider keys are missing.
     */
    public function verifyIdentity(
        string $type,
        string $idNumber,
        string $firstName,
        string $lastName,
        ?User $user = null
    ): array {
        $cleanType   = strtolower(trim($type));
        $cleanNumber = trim($idNumber);

        if ($cleanType === 'bvn' && !ValidBvn::isValidFormat($cleanNumber)) {
            return [
                'status'   => false,
                'message'  => 'Please enter a valid 11-digit Bank Verification Number (BVN).',
                'provider' => $this->getActiveProvider(),
            ];
        }

        if ($cleanType === 'nin' && !preg_match('/^\d{11}$/', $cleanNumber)) {
            return [
                'status'   => false,
                'message'  => 'Please enter a valid 11-digit National Identification Number (NIN).',
                'provider' => $this->getActiveProvider(),
            ];
        }

        $provider = $this->getActiveProvider();

        // ── 1. PAYSCRIBE PROVIDER ─────────────────────────────────────────────
        if ($provider === 'payscribe') {
            if (!$this->payscribeKycService->isConfigured()) {
                return [
                    'status'   => false,
                    'message'  => 'Identity verification service is not configured. Please contact support.',
                    'provider' => 'payscribe',
                ];
            }

            $result = $this->payscribeKycService->lookupIdentity($cleanType, $cleanNumber, $firstName, $lastName);
            $result['provider'] = 'payscribe';
            return $result;
        }

        // ── 2. QOREID PROVIDER (DEFAULT) ──────────────────────────────────────
        if (!$this->qoreIDService->isConfigured()) {
            return [
                'status'   => false,
                'message'  => 'Identity verification service is not configured. Please contact support.',
                'provider' => 'qoreid',
            ];
        }

        $result = $this->qoreIDService->verifyIdentity($cleanType, $cleanNumber, $firstName, $lastName);
        $result['provider'] = 'qoreid';
        if ($result['status'] && empty($result['message'])) {
            $result['message'] = 'Identity verified successfully via QoreID.';
        }
        return $result;
    }
}
