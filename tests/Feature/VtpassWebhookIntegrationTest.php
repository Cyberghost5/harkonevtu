<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\ServiceTransaction;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VtpassWebhookIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        AppSetting::set('vtpass_status', '1');
        AppSetting::set('vtpass_api_key', 'test_vtpass_api');
        AppSetting::set('vtpass_secret_key', 'test_vtpass_secret');
        config([
            'services.vtpass.api_key'    => 'test_vtpass_api',
            'services.vtpass.secret_key' => 'test_vtpass_secret',
            'services.vtpass.base_url'   => 'https://vtpass.com',
        ]);
    }

    public function test_vtpass_webhook_updates_status_to_success_on_delivered(): void
    {
        $user = User::factory()->create();
        $wallet = $user->wallet()->create(['balance' => 5000, 'total_spent' => 1000]);

        $walletTxn = WalletTransaction::create([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'type' => 'debit',
            'amount' => 1000,
            'balance_before' => 6000,
            'balance_after' => 5000,
            'description' => 'MTN Data Purchase',
            'reference' => 'VTP_REQ_1001',
            'status' => 'success',
        ]);

        $serviceTxn = ServiceTransaction::create([
            'user_id' => $user->id,
            'wallet_transaction_id' => $walletTxn->id,
            'service_type' => 'data',
            'provider' => 'mtn',
            'recipient' => '08012345678',
            'amount' => 1000,
            'status' => 'pending',
            'reference' => 'VTP_REQ_1001',
            'api_reference' => 'VTP_REQ_1001',
        ]);

        Http::fake([
            'https://vtpass.com/api/requery' => Http::response([
                'code'    => '000',
                'content' => ['transactions' => ['status' => 'delivered', 'requestId' => 'VTP_REQ_1001']],
            ], 200),
        ]);

        $webhookPayload = [
            'code' => '000',
            'response_description' => 'TRANSACTION SUCCESSFUL',
            'requestId' => 'VTP_REQ_1001',
            'amount' => '1000.00',
            'content' => [
                'transactions' => [
                    'status' => 'delivered',
                    'product_name' => 'MTN Data',
                    'transactionId' => 'VTP_REQ_1001',
                    'requestId' => 'VTP_REQ_1001',
                    'amount' => 1000,
                    'phone' => '08012345678',
                ],
            ],
        ];

        $response = $this->postJson(route('webhook.vtpass'), $webhookPayload);

        $response->assertStatus(200);
        $response->assertJson(['status' => 'ok']);

        $this->assertDatabaseHas('service_transactions', [
            'id' => $serviceTxn->id,
            'status' => 'success',
        ]);
    }

    public function test_vtpass_webhook_refunds_wallet_on_failed_transaction(): void
    {
        $user = User::factory()->create();
        $wallet = $user->wallet()->create(['balance' => 4000, 'total_spent' => 1000]);

        $walletTxn = WalletTransaction::create([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'type' => 'debit',
            'amount' => 1000,
            'balance_before' => 5000,
            'balance_after' => 4000,
            'description' => 'Glo Airtime Purchase',
            'reference' => 'VTP_REQ_1002',
            'status' => 'success',
        ]);

        $serviceTxn = ServiceTransaction::create([
            'user_id' => $user->id,
            'wallet_transaction_id' => $walletTxn->id,
            'service_type' => 'airtime',
            'provider' => 'glo',
            'recipient' => '08050000000',
            'amount' => 1000,
            'status' => 'pending',
            'reference' => 'VTP_REQ_1002',
            'api_reference' => 'VTP_REQ_1002',
        ]);

        Http::fake([
            'https://vtpass.com/api/requery' => Http::response([
                'code'    => '016',
                'content' => ['transactions' => ['status' => 'failed', 'requestId' => 'VTP_REQ_1002']],
            ], 200),
        ]);

        $webhookPayload = [
            'code' => '016',
            'response_description' => 'TRANSACTION FAILED',
            'requestId' => 'VTP_REQ_1002',
            'content' => [
                'transactions' => [
                    'status' => 'failed',
                    'transactionId' => 'VTP_REQ_1002',
                    'requestId' => 'VTP_REQ_1002',
                ],
            ],
        ];

        $response = $this->postJson(route('webhook.vtpass'), $webhookPayload);

        $response->assertStatus(200);

        $this->assertDatabaseHas('service_transactions', [
            'id' => $serviceTxn->id,
            'status' => 'refunded',
        ]);

        $this->assertEquals(5000, (float) $wallet->fresh()->balance);

        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $user->id,
            'type' => 'credit',
            'amount' => 1000,
            'reference' => 'REF_VTP_REQ_1002',
        ]);
    }

    public function test_spoofed_vtpass_or_smeplug_failed_webhook_cannot_refund_delivered_transaction(): void
    {
        AppSetting::set('smeplug_status', '1');
        AppSetting::set('smeplug_private_key', 'smeplug_test_key');
        config(['services.smeplug.private_key' => 'smeplug_test_key', 'services.smeplug.base_url' => 'https://smeplug.ng/api/v1']);

        $user = User::factory()->create();
        $wallet = $user->wallet()->create(['balance' => 1000, 'total_spent' => 500]);

        $walletTxn = WalletTransaction::create([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'type' => 'debit',
            'amount' => 500,
            'balance_before' => 1500,
            'balance_after' => 1000,
            'description' => 'MTN Airtime Purchase',
            'reference' => 'TXN_DELIVERED_999',
            'status' => 'success',
        ]);

        $serviceTxn = ServiceTransaction::create([
            'user_id' => $user->id,
            'wallet_transaction_id' => $walletTxn->id,
            'service_type' => 'airtime',
            'provider' => 'mtn',
            'recipient' => '08030001111',
            'amount' => 500,
            'status' => 'success',
            'reference' => 'TXN_DELIVERED_999',
            'api_reference' => 'API_DELIVERED_999',
        ]);

        // Even if provider requery said failed, already-success transactions cannot be auto-refunded via webhook,
        // and spoofed failure against a delivered requery must definitely not refund
        Http::fake([
            'https://vtpass.com/api/requery' => Http::response([
                'code'    => '000',
                'content' => ['transactions' => ['status' => 'delivered', 'requestId' => 'API_DELIVERED_999']],
            ], 200),
            'https://smeplug.ng/api/v1/transactions/*' => Http::response([
                'status' => true,
                'data'   => ['status' => 'success', 'reference' => 'API_DELIVERED_999'],
            ], 200),
        ]);

        $this->postJson(route('webhook.vtpass'), [
            'code'      => '016',
            'requestId' => 'TXN_DELIVERED_999',
            'content'   => ['transactions' => ['status' => 'failed']],
        ])->assertStatus(200);

        $this->postJson(route('webhook.smeplug'), [
            'transaction' => [
                'status'             => 'failed',
                'reference'          => 'API_DELIVERED_999',
                'customer_reference' => 'TXN_DELIVERED_999',
            ],
        ])->assertStatus(200);

        $this->assertEquals(1000, (float) $wallet->fresh()->balance);
        $this->assertEquals('success', $serviceTxn->fresh()->status);
        $this->assertDatabaseMissing('wallet_transactions', ['reference' => 'REF_TXN_DELIVERED_999']);
    }
}
