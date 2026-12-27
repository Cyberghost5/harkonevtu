<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\AppSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KycVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        AppSetting::set('email_verification', '0');
        AppSetting::set('otp_verification', '0');
    }

    public function test_guest_is_redirected_from_kyc_index(): void
    {
        $response = $this->get(route('kyc.index'));
        $response->assertRedirect(route('login'));
    }

    public function test_user_can_access_kyc_index(): void
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'is_active' => true,
            'transaction_pin' => bcrypt('1234'),
            'phone_verified_at' => now(),
        ]);

        $this->actingAs($user);

        $response = $this->get(route('kyc.index'));
        $response->assertStatus(200);
        $response->assertSee('KYC Verification');
    }

    public function test_submitting_invalid_kyc_data_fails_validation(): void
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'is_active' => true,
            'transaction_pin' => bcrypt('1234'),
            'phone_verified_at' => now(),
        ]);

        $this->actingAs($user);

        $response = $this->postJson(route('kyc.submit'), [
            'id_type' => 'invalid_type',
            'id_number' => '12345', // must be 11 digits
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['id_type', 'id_number']);
    }

    public function test_unconfigured_kyc_provider_fails_closed_instead_of_simulating(): void
    {
        // Set QoreID to unconfigured — must NEVER auto-verify
        AppSetting::set('qoreid_client_key', '');
        AppSetting::set('qoreid_secret_key', '');

        $user = User::factory()->create([
            'name' => 'Alice Smith',
            'is_admin' => false,
            'is_active' => true,
            'kyc_status' => 'pending',
            'transaction_pin' => bcrypt('1234'),
            'phone_verified_at' => now(),
        ]);

        $this->actingAs($user);

        $response = $this->postJson(route('kyc.submit'), [
            'id_type' => 'bvn',
            'id_number' => '22394857162',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('status', false);

        $user->refresh();
        $this->assertEquals('pending', $user->kyc_status);
    }

    public function test_dummy_and_malformed_bvns_are_rejected_everywhere(): void
    {
        AppSetting::set('qoreid_client_key', 'test_client_key');
        AppSetting::set('qoreid_secret_key', 'test_secret_key');
        AppSetting::set('paystack_status', '1');
        AppSetting::set('paystack_secret_key', 'sk_test_paystack');

        $user = User::factory()->create([
            'name' => 'Alice Smith',
            'is_admin' => false,
            'is_active' => true,
            'kyc_status' => 'pending',
            'transaction_pin' => bcrypt('1234'),
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
        ]);
        $token = $user->createToken('test')->plainTextToken;

        Http::fake();

        $badBvns = ['123456789', '12345678901', '01234567890', '11111111111', '00000000000', '22222222222', '22113344556'];
        foreach ($badBvns as $badBvn) {
            $this->assertFalse(\App\Rules\ValidBvn::isValidFormat($badBvn), "Expected {$badBvn} to fail BVN format check.");
        }

        // Verify all 4 KYC & DVA endpoints reject representative malformed/dummy BVNs
        foreach (['123456789', '12345678901'] as $badBvn) {
            $this->actingAs($user)->postJson(route('kyc.submit'), [
                'id_type'   => 'bvn',
                'id_number' => $badBvn,
            ])->assertStatus(422)->assertJsonValidationErrors('id_number');

            $this->actingAs($user)->postJson(route('wallet.fund.auto.generate'), [
                'bvn' => $badBvn,
            ])->assertStatus(422)->assertJsonValidationErrors('bvn');

            $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/v1/user/dva/generate', [
                'bvn' => $badBvn,
            ])->assertStatus(422);

            $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/v1/kyc/submit', [
                'id_type' => 'bvn',
                'bvn'     => $badBvn,
            ])->assertStatus(422);
        }

        Http::assertNothingSent();
        $this->assertEquals('pending', $user->fresh()->kyc_status);
    }

    public function test_paystack_only_dva_without_kyc_does_not_auto_verify_kyc(): void
    {
        AppSetting::set('qoreid_client_key', '');
        AppSetting::set('qoreid_secret_key', '');
        AppSetting::set('paystack_status', '1');
        AppSetting::set('paystack_secret_key', 'sk_test_paystack');
        AppSetting::set('payscribe_status', '0');
        AppSetting::set('monnify_status', '0');
        AppSetting::set('flutterwave_status', '0');

        $user = User::factory()->create([
            'name' => 'Pam Beesly',
            'is_admin' => false,
            'is_active' => true,
            'kyc_status' => 'pending',
            'transaction_pin' => bcrypt('1234'),
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
        ]);

        Http::fake([
            'https://api.paystack.co/customer' => Http::response([
                'status' => true,
                'data'   => ['customer_code' => 'CUS_TEST_123'],
            ], 200),
            'https://api.paystack.co/dedicated_account' => Http::response([
                'status' => true,
                'data'   => [
                    'account_number' => '1234567890',
                    'account_name'   => 'VTU/PAM BEESLY',
                    'bank'           => ['name' => 'Wema Bank'],
                ],
            ], 200),
        ]);

        $this->actingAs($user)->postJson(route('wallet.fund.auto.generate'), [
            'bvn' => '22394857162',
        ])->assertStatus(200);

        $this->assertEquals('pending', $user->fresh()->kyc_status);
    }

    public function test_dva_generation_rejects_wrong_bvn_via_configured_kyc_provider(): void
    {
        AppSetting::set('kyc_provider', 'payscribe');
        AppSetting::set('payscribe_secret_key', 'ps_sec_test_123');
        config(['services.payscribe.secret_key' => 'ps_sec_test_123']);
        AppSetting::set('payscribe_status', '1');
        AppSetting::set('paystack_status', '0');
        AppSetting::set('flutterwave_status', '0');
        AppSetting::set('monnify_status', '0');

        $user = User::factory()->create([
            'name' => 'John Doe',
            'is_admin' => false,
            'is_active' => true,
            'kyc_status' => 'pending',
            'transaction_pin' => bcrypt('1234'),
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
        ]);

        Http::fake([
            'https://api.payscribe.ng/api/v1/kyc/lookup*' => Http::response([
                'status'      => false,
                'description' => 'Invalid BVN or Record not found',
                'status_code' => 404,
            ], 404),
        ]);

        $response = $this->actingAs($user)->postJson(route('wallet.fund.auto.generate'), [
            'bvn' => '22394857162',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
        $this->assertEquals('rejected', $user->fresh()->kyc_status);
        $this->assertDatabaseCount('virtual_accounts', 0);
    }

    public function test_simulated_kyc_verification_fails_if_profile_name_is_incomplete(): void
    {
        AppSetting::set('qoreid_client_key', '');
        AppSetting::set('qoreid_secret_key', '');

        $user = User::factory()->create([
            'name' => 'SingleNameOnly', // no space, cannot separate first/last name
            'is_admin' => false,
            'is_active' => true,
            'kyc_status' => 'pending',
            'transaction_pin' => bcrypt('1234'),
            'phone_verified_at' => now(),
        ]);

        $this->actingAs($user);

        $response = $this->postJson(route('kyc.submit'), [
            'id_type' => 'nin',
            'id_number' => '12345678901',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('status', false);
        $response->assertJsonFragment([
            'message' => 'Please update your full name (First and Last Name separated by a space) in profile settings before verifying KYC.'
        ]);

        $user->refresh();
        $this->assertEquals('pending', $user->kyc_status); // remains pending because validation halted before updating status
    }

    public function test_live_qoreid_api_verification_flow(): void
    {
        // Configure keys
        AppSetting::set('qoreid_client_key', 'test_client_key');
        AppSetting::set('qoreid_secret_key', 'test_secret_key');
        AppSetting::set('qoreid_mode', 'sandbox');

        $user = User::factory()->create([
            'name' => 'Alice Smith',
            'is_admin' => false,
            'is_active' => true,
            'kyc_status' => 'pending',
            'transaction_pin' => bcrypt('1234'),
            'phone_verified_at' => now(),
        ]);

        $this->actingAs($user);

        // Fake QoreID API endpoints
        Http::fake([
            'https://api.qoreid.com/token' => Http::response([
                'accessToken' => 'mock_token_abc123'
            ], 200),
            'https://api.qoreid.com/v1/ng/identities/nin/*' => Http::response([
                'summary' => [
                    'nin_match' => [
                        'status' => 'MATCH'
                    ]
                ]
            ], 200),
        ]);

        $response = $this->postJson(route('kyc.submit'), [
            'id_type' => 'nin',
            'id_number' => '12345678901',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', true);

        $user->refresh();
        $this->assertEquals('verified', $user->kyc_status);
    }

    public function test_submitting_verification_with_insufficient_wallet_balance_fails(): void
    {
        AppSetting::set('kyc_fee', '1000');

        $user = User::factory()->create([
            'name' => 'Alice Smith',
            'is_admin' => false,
            'is_active' => true,
            'kyc_status' => 'pending',
            'transaction_pin' => bcrypt('1234'),
            'phone_verified_at' => now(),
        ]);
        
        $user->wallet()->create(['balance' => 500.00]); // Less than 1000 fee

        $this->actingAs($user);

        $response = $this->postJson(route('kyc.submit'), [
            'id_type' => 'nin',
            'id_number' => '12345678901',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('status', false);
        $response->assertJsonFragment([
            'message' => 'Insufficient wallet balance. You need ₦1,000.00 in your account to verify your KYC.'
        ]);

        $user->refresh();
        $this->assertEquals('pending', $user->kyc_status);
    }

    public function test_submitting_verification_with_sufficient_wallet_balance_debits_fee_and_succeeds(): void
    {
        AppSetting::set('kyc_fee', '1000');
        AppSetting::set('qoreid_client_key', 'test_client_key');
        AppSetting::set('qoreid_secret_key', 'test_secret_key');

        Http::fake([
            'https://api.qoreid.com/token' => Http::response(['accessToken' => 'mock_token_fee'], 200),
            'https://api.qoreid.com/v1/ng/identities/nin/*' => Http::response([
                'summary' => ['nin_match' => ['status' => 'MATCH']],
            ], 200),
        ]);

        $user = User::factory()->create([
            'name' => 'Alice Smith',
            'is_admin' => false,
            'is_active' => true,
            'kyc_status' => 'pending',
            'transaction_pin' => bcrypt('1234'),
            'phone_verified_at' => now(),
        ]);
        
        $wallet = $user->wallet()->create(['balance' => 1500.00]); // More than 1000 fee

        $this->actingAs($user);

        $response = $this->postJson(route('kyc.submit'), [
            'id_type' => 'nin',
            'id_number' => '12345678901',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', true);

        $user->refresh();
        $wallet->refresh();
        $this->assertEquals('verified', $user->kyc_status);
        $this->assertEquals(500.00, $wallet->balance);

        // Assert transaction was recorded
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'type' => 'debit',
            'amount' => 1000.00,
            'balance_before' => 1500.00,
            'balance_after' => 500.00,
            'status' => 'success',
        ]);
    }
}
