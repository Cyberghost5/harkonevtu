<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\NetworkAirtime;
use App\Models\User;
use App\Models\VirtualAccount;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentWebhookSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        AppSetting::set('email_verification', '0');
        AppSetting::set('otp_verification', '0');

        $this->user = User::factory()->create([
            'name'            => 'Ada Lovelace',
            'username'        => 'adalovelace',
            'email'           => 'ada@example.com',
            'phone'           => '08031234567',
            'transaction_pin' => bcrypt('1234'),
            'is_active'       => true,
        ]);
        $this->user->wallet()->create([
            'balance'      => 100.00,
            'total_funded' => 100.00,
            'total_spent'  => 0.00,
        ]);
    }

    public function test_flutterwave_webhook_fails_closed_when_disabled_or_hash_empty(): void
    {
        // 1. Both disabled and hash empty -> must NOT return 200 or log verified
        AppSetting::set('flutterwave_status', '0');
        AppSetting::set('flutterwave_hash', '');
        config(['services.flutterwave.hash' => null]);

        Cache::put('funding_intent_PSC_SPOOF_1', [
            'user_id' => $this->user->id,
            'amount'  => 50000.0,
            'charge'  => 0.0,
            'total'   => 50000.0,
            'gateway' => 'payscribe',
        ], now()->addHour());

        $spoofPayload = [
            'event' => 'charge.completed',
            'data'  => [
                'id'       => 9999999,
                'tx_ref'   => 'PSC_SPOOF_1',
                'amount'   => 50000,
                'currency' => 'NGN',
                'status'   => 'successful',
                'customer' => ['email' => $this->user->email],
            ],
        ];

        Http::fake();

        $resDisabled = $this->postJson(route('webhook.flutterwave'), $spoofPayload);
        $this->assertContains($resDisabled->status(), [401, 403]);
        $this->assertEquals(100.00, (float) $this->user->wallet()->value('balance'));
        Http::assertNothingSent();

        // 2. Enabled, but hash unconfigured -> sending empty/no verif-hash must return 401
        AppSetting::set('flutterwave_status', '1');
        $resEmptyHash = $this->postJson(route('webhook.flutterwave'), $spoofPayload);
        $resEmptyHash->assertStatus(401);
        $this->assertEquals(100.00, (float) $this->user->wallet()->value('balance'));
        Http::assertNothingSent();
    }

    public function test_flutterwave_webhook_rejects_cross_gateway_reference_and_always_verifies_api(): void
    {
        AppSetting::set('flutterwave_status', '1');
        AppSetting::set('flutterwave_hash', 'flw_secret_hash_abc');
        AppSetting::set('flutterwave_secret_key', 'FLWSECK_TEST_SECRET');
        config([
            'services.flutterwave.hash'       => 'flw_secret_hash_abc',
            'services.flutterwave.secret_key' => 'FLWSECK_TEST_SECRET',
        ]);

        // Pending Payscribe intent in cache
        Cache::put('funding_intent_PSC999888777', [
            'user_id' => $this->user->id,
            'amount'  => 20000.0,
            'charge'  => 0.0,
            'total'   => 20000.0,
            'gateway' => 'payscribe',
        ], now()->addHour());

        Http::fake([
            'https://api.flutterwave.com/v3/transactions/555111/verify' => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'       => 555111,
                    'tx_ref'   => 'FLW111222333',
                    'flw_ref'  => 'FLW_REF_555111',
                    'status'   => 'failed',
                    'amount'   => 2050,
                    'currency' => 'NGN',
                ],
            ], 200),
            'https://api.flutterwave.com/v3/transactions/555222/verify' => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'       => 555222,
                    'tx_ref'   => 'FLW111222333',
                    'flw_ref'  => 'FLW_REF_555222',
                    'status'   => 'successful',
                    'amount'   => 2050,
                    'currency' => 'NGN',
                    'customer' => ['email' => $this->user->email],
                ],
            ], 200),
        ]);

        // Even with a valid verif-hash, Flutterwave must refuse Payscribe PSC reference!
        $resCross = $this->withHeaders(['verif-hash' => 'flw_secret_hash_abc'])
            ->postJson(route('webhook.flutterwave'), [
                'event' => 'charge.completed',
                'data'  => [
                    'id'       => 1234567,
                    'tx_ref'   => 'PSC999888777',
                    'amount'   => 20000,
                    'currency' => 'NGN',
                    'status'   => 'successful',
                    'customer' => ['email' => $this->user->email],
                ],
            ]);

        $resCross->assertStatus(422);
        $this->assertEquals(100.00, (float) $this->user->wallet()->value('balance'));
        Http::assertNothingSent();

        // Now test valid FLW intent: must STILL call Flutterwave verify API and reject if Flutterwave says failed
        Cache::put('funding_intent_FLW111222333', [
            'user_id' => $this->user->id,
            'amount'  => 2000.0,
            'charge'  => 50.0,
            'total'   => 2050.0,
            'gateway' => 'flutterwave',
        ], now()->addHour());

        // Fake status=successful in webhook payload, but API says failed -> MUST NOT credit!
        $this->withHeaders(['verif-hash' => 'flw_secret_hash_abc'])
            ->postJson(route('webhook.flutterwave'), [
                'event' => 'charge.completed',
                'data'  => [
                    'id'       => 555111,
                    'tx_ref'   => 'FLW111222333',
                    'amount'   => 2050,
                    'currency' => 'NGN',
                    'status'   => 'successful',
                ],
            ])->assertStatus(200);
        $this->assertEquals(100.00, (float) $this->user->wallet()->value('balance'));

        // Valid verified Flutterwave payment credits once + idempotent on duplicate delivery
        $this->withHeaders(['verif-hash' => 'flw_secret_hash_abc'])
            ->postJson(route('webhook.flutterwave'), [
                'event' => 'charge.completed',
                'data'  => [
                    'id'       => 555222,
                    'tx_ref'   => 'FLW111222333',
                    'amount'   => 2050,
                    'currency' => 'NGN',
                    'status'   => 'successful',
                ],
            ])->assertStatus(200);
        $this->assertEquals(2100.00, (float) $this->user->wallet()->value('balance'));

        // Duplicate replay does not credit again
        $this->withHeaders(['verif-hash' => 'flw_secret_hash_abc'])
            ->postJson(route('webhook.flutterwave'), [
                'event' => 'charge.completed',
                'data'  => [
                    'id'       => 555222,
                    'tx_ref'   => 'FLW111222333',
                    'amount'   => 2050,
                    'currency' => 'NGN',
                    'status'   => 'successful',
                ],
            ])->assertStatus(200);
        $this->assertEquals(2100.00, (float) $this->user->wallet()->value('balance'));
    }

    public function test_paystack_monnify_and_payscribe_webhooks_fail_closed_and_block_cross_gateway_spoofing(): void
    {
        // 1. Paystack empty secret -> 401
        AppSetting::set('paystack_status', '1');
        AppSetting::set('paystack_secret_key', '');
        config(['services.paystack.secret_key' => null]);

        $this->postJson(route('webhook.paystack'), ['event' => 'charge.success', 'data' => ['reference' => 'PST_1']])
            ->assertStatus(401);

        // Paystack disabled -> 403
        AppSetting::set('paystack_status', '0');
        $this->postJson(route('webhook.paystack'), ['event' => 'charge.success', 'data' => ['reference' => 'PST_1']])
            ->assertStatus(403);

        // Paystack enabled & signed, but FLW reference -> 422
        AppSetting::set('paystack_status', '1');
        AppSetting::set('paystack_secret_key', 'sk_test_paystack_123');
        config(['services.paystack.secret_key' => 'sk_test_paystack_123']);

        $psBody = json_encode(['event' => 'charge.success', 'data' => ['reference' => 'FLW_SPOOF_99']]);
        $psSig  = hash_hmac('sha512', $psBody, 'sk_test_paystack_123');
        $this->call('POST', '/webhook/paystack', [], [], [], [
            'HTTP_X_PAYSTACK_SIGNATURE' => $psSig,
            'CONTENT_TYPE'              => 'application/json',
        ], $psBody)->assertStatus(422);

        // 2. Monnify empty secret -> 401, disabled -> 403
        AppSetting::set('monnify_status', '1');
        AppSetting::set('monnify_secret_key', '');
        config(['services.monnify.secret_key' => null]);
        $this->postJson(route('webhook.monnify'), ['eventType' => 'SUCCESSFUL_TRANSACTION'])->assertStatus(401);

        AppSetting::set('monnify_status', '0');
        $this->postJson(route('webhook.monnify'), ['eventType' => 'SUCCESSFUL_TRANSACTION'])->assertStatus(403);

        // 3. PayScribe with only pk_ public key configured (no secret) -> must reject 401
        AppSetting::set('payscribe_status', '1');
        AppSetting::set('payscribe_public_key', 'pk_live_only_public');
        AppSetting::set('payscribe_secret_key', '');
        config(['services.payscribe.secret_key' => null, 'services.payscribe.webhook_secret' => null]);

        $pscBody = json_encode(['event' => 'payment_link.paid', 'ref' => 'PSC_FAKE_1', 'amount' => 5000]);
        $badSig  = hash_hmac('sha256', $pscBody, 'pk_live_only_public');
        $this->call('POST', '/webhook/payscribe', [], [], [], [
            'HTTP_X_PAYSCRIBE_SIGNATURE' => $badSig,
            'CONTENT_TYPE'               => 'application/json',
        ], $pscBody)->assertStatus(401);

        $this->assertEquals(100.00, (float) $this->user->wallet()->value('balance'));
    }

    public function test_soft_deleting_user_sets_is_active_zero_and_revokes_api_tokens(): void
    {
        $token = $this->user->createToken('mobile-app')->plainTextToken;
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $admin = User::factory()->create([
            'is_admin'       => true,
            'is_super_admin' => true,
            'is_active'      => true,
        ]);

        // 1. Admin soft-delete
        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $this->user))
            ->assertRedirect(route('admin.users.index'));

        $deleted = User::withTrashed()->findOrFail($this->user->id);
        $this->assertTrue($deleted->trashed());
        $this->assertFalse((bool) $deleted->is_active);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Clear in-memory web guard so auth:sanctum evaluates the revoked Bearer token
        $this->app['auth']->forgetGuards();

        // Revoked token cannot access API
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/v1/wallet/balance')
            ->assertStatus(401);

        // 2. Web self-delete also sets is_active = 0 & revokes Sanctum tokens
        $webUser = User::factory()->create([
            'password'          => bcrypt('password123'),
            'transaction_pin'   => bcrypt('1234'),
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
            'is_active'         => true,
        ]);
        $webUser->createToken('mobile-app');
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->actingAs($webUser)
            ->delete(route('settings.delete'), ['confirm_password' => 'password123'])
            ->assertRedirect(route('login'));

        $webDeleted = User::withTrashed()->findOrFail($webUser->id);
        $this->assertFalse((bool) $webDeleted->is_active);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_disposable_emails_are_rejected_and_rate_limits_apply(): void
    {
        // 1. Web registration blocks disposable domain
        $this->post('/register', [
            'name'                  => 'Test Person',
            'email'                 => 'fraud@mailinator.com',
            'phone'                 => '08051112233',
            'password'              => 'SecretPass123',
            'password_confirmation' => 'SecretPass123',
            'terms'                 => '1',
        ])->assertSessionHasErrors('email');

        // 2. API registration blocks disposable subdomain/domain
        $this->postJson('/api/v1/auth/register', [
            'name'                  => 'Test Person',
            'email'                 => 'scammer@sub.yopmail.com',
            'phone'                 => '08051112244',
            'password'              => 'SecretPass123',
            'password_confirmation' => 'SecretPass123',
        ])->assertStatus(422)->assertJsonValidationErrors('email');

        // 3. Rate limit on API login (10/min -> 11th returns 429)
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'login'    => 'ada@example.com',
                'password' => 'wrongpass',
            ])->assertStatus(401);
        }
        $this->postJson('/api/v1/auth/login', [
            'login'    => 'ada@example.com',
            'password' => 'wrongpass',
        ])->assertStatus(429);

        // 4. Rate limit on purchase endpoint (20/min -> 21st returns 429)
        NetworkAirtime::updateOrCreate(
            ['network_key' => 'mtn'],
            ['name' => 'MTN', 'enabled' => true, 'vtpass_id' => 'mtn']
        );

        $token = $this->user->createToken('rate-test')->plainTextToken;
        for ($i = 0; $i < 20; $i++) {
            $this->withHeader('Authorization', 'Bearer ' . $token)
                ->postJson('/api/v1/airtime/purchase', [])
                ->assertStatus(422);
        }
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/airtime/purchase', [])
            ->assertStatus(429);
    }
}
