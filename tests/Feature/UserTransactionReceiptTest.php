<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\ServiceTransaction;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserTransactionReceiptTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected User $otherUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'transaction_pin'   => bcrypt('1234'),
            'phone_verified_at' => now(),
        ]);
        $this->user->wallet()->create(['balance' => 5000.00]);

        $this->otherUser = User::factory()->create([
            'transaction_pin'   => bcrypt('1234'),
            'phone_verified_at' => now(),
        ]);
        $this->otherUser->wallet()->create(['balance' => 1000.00]);

        AppSetting::set('support_whatsapp', '08012345678');
        AppSetting::set('site_name', 'HarkoneVTU');
    }

    public function test_user_can_view_service_transaction_receipt_with_epin_credentials_and_whatsapp_link(): void
    {
        $tx = ServiceTransaction::create([
            'user_id'      => $this->user->id,
            'service_type' => 'epin',
            'provider'     => 'neco',
            'recipient'    => '08091112233',
            'amount'       => 2200.00,
            'status'       => 'success',
            'reference'    => 'EPN-TEST-001',
            'api_response' => [
                'message' => [
                    'details' => [
                        'title' => 'NECO Result Checker',
                        'epins' => [
                            [
                                'name'   => 'NECO Result Checker',
                                'pin'    => '737838241222',
                                'serial' => 'SER-001',
                            ],
                        ],
                    ],
                ],
                'pins'   => [],
                'tokens' => [],
            ],
        ]);

        $response = $this->actingAs($this->user)->get(route('transactions.show', ['type' => 'service', 'id' => $tx->id]));

        $response->assertStatus(200);
        $response->assertSee('EPN-TEST-001');
        $response->assertSee('737838241222');
        $response->assertSee('SER-001');
        $response->assertSee('window.print()');
        $response->assertSee('#pin-modal', false);
        $response->assertSee('Share on WhatsApp');
        $response->assertSee('https://wa.me/2348012345678?text=');
    }

    public function test_user_can_view_wallet_transaction_receipt_and_transactions_index_has_clickable_links(): void
    {
        $wallet = $this->user->wallet;
        $wTx = WalletTransaction::create([
            'user_id'        => $this->user->id,
            'wallet_id'      => $wallet->id,
            'type'           => 'credit',
            'amount'         => 3000.00,
            'balance_before' => 2000.00,
            'balance_after'  => 5000.00,
            'description'    => 'Wallet Funding via Paystack',
            'reference'      => 'FND-TEST-999',
            'status'         => 'success',
        ]);

        $indexResp = $this->actingAs($this->user)->get(route('transactions', ['tab' => 'wallet']));
        $indexResp->assertStatus(200);
        $indexResp->assertSee(route('transactions.show', ['type' => 'wallet', 'id' => $wTx->id]));

        $showResp = $this->actingAs($this->user)->get(route('transactions.show', ['type' => 'wallet', 'id' => $wTx->id]));
        $showResp->assertStatus(200);
        $showResp->assertSee('FND-TEST-999');
        $showResp->assertSee('Wallet Funding via Paystack');
        $showResp->assertSee('Share on WhatsApp');
    }

    public function test_user_cannot_view_another_users_transaction(): void
    {
        $tx = ServiceTransaction::create([
            'user_id'      => $this->otherUser->id,
            'service_type' => 'airtime',
            'provider'     => 'mtn',
            'recipient'    => '08031234567',
            'amount'       => 500.00,
            'status'       => 'success',
            'reference'    => 'AIR-OTHER-123',
        ]);

        $response = $this->actingAs($this->user)->get(route('transactions.show', ['type' => 'service', 'id' => $tx->id]));
        $response->assertStatus(404);
    }
}
