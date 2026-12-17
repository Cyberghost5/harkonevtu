<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\ExamPinType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PayscribeExamPinIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected ExamPinType $waec;
    protected ExamPinType $neco;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'transaction_pin'   => bcrypt('1234'),
            'phone_verified_at' => now(),
        ]);
        $this->user->wallet()->create(['balance' => 10000.00]);

        $this->waec = ExamPinType::updateOrCreate(
            ['slug' => 'waec'],
            [
                'name'                 => 'WAEC Result Checker PIN',
                'amount'               => 3600.00,
                'vtpass_service_id'    => 'waec',
                'easyaccess_endpoint'  => '/api/waec_v2.php',
                'payscribe_service_id' => 'waec',
                'instructions'         => 'Check WAEC result online.',
                'is_active'            => true,
            ]
        );

        $this->neco = ExamPinType::updateOrCreate(
            ['slug' => 'neco'],
            [
                'name'                 => 'NECO Result Checker PIN',
                'amount'               => 1400.00,
                'vtpass_service_id'    => 'neco',
                'easyaccess_endpoint'  => '/api/neco_v2.php',
                'payscribe_service_id' => 'neco',
                'instructions'         => 'Check NECO result online.',
                'is_active'            => true,
            ]
        );

        AppSetting::set('payscribe_secret_key', 'test_payscribe_secret_key');
        AppSetting::set('payscribe_public_key', 'test_payscribe_public_key');
        config(['services.payscribe.secret_key' => 'test_payscribe_secret_key']);
        config(['services.payscribe.public_key' => 'test_payscribe_public_key']);
        AppSetting::set('payscribe_status', '1');
        AppSetting::set('service_epins', '1');
    }

    public function test_web_exam_pin_purchase_routes_to_payscribe_success(): void
    {
        AppSetting::set('epins_api', 'payscribe');

        Http::fake([
            'https://api.payscribe.ng/api/v1/epins/vend' => Http::response([
                'status'  => true,
                'message' => 'Transaction Successful',
                'data'    => [
                    'trans_id' => 'PS-EPN-998811',
                    'cards'    => [
                        [
                            'pin'    => '112233445566',
                            'serial' => 'WRC12345678',
                        ],
                        [
                            'pin'    => '998877665544',
                            'serial' => 'WRC87654321',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($this->user);

        $response = $this->postJson(route('services.epins.purchase'), [
            'exam_type_id'    => $this->waec->id,
            'quantity'        => 2,
            'phone'           => '08031112233',
            'transaction_pin' => '1234',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('quantity', 2);
        $response->assertJsonCount(2, 'pins');
        $response->assertJsonPath('pins.0.pin', '112233445566');
        $response->assertJsonPath('pins.0.serial', 'WRC12345678');

        // 10000 - (3600 * 2) = 2800
        $this->user->wallet->refresh();
        $this->assertEquals(2800.00, $this->user->wallet->balance);

        $this->assertDatabaseHas('service_transactions', [
            'user_id'       => $this->user->id,
            'service_type'  => 'epin',
            'provider'      => 'waec',
            'recipient'     => '08031112233',
            'amount'        => 7200.00,
            'status'        => 'success',
            'api_reference' => 'PS-EPN-998811',
        ]);

        $this->assertDatabaseHas('api_logs', [
            'service'  => 'epin',
            'provider' => 'payscribe',
            'success'  => true,
        ]);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://api.payscribe.ng/api/v1/epins/vend'
                && ($request['service'] === 'waec' || $request['id'] === 'waec')
                && ($request['quantity'] === 2 || $request['qty'] === 2);
        });
    }

    public function test_api_exam_pin_purchase_routes_to_payscribe_success(): void
    {
        AppSetting::set('epins_api', 'payscribe');

        Http::fake([
            'https://api.payscribe.ng/api/v1/epins/vend' => Http::response([
                'status'  => true,
                'message' => 'Transaction Successful',
                'details' => [
                    'transid' => 'PS-EPN-NECO-001',
                    'tokens'  => [
                        [
                            'pin'    => '998822110022',
                            'serial' => 'NEC123000',
                        ],
                    ],
                ],
            ], 200),
        ]);

        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/v1/bills/exam-pins/purchase', [
            'exam_type_id'    => $this->neco->id,
            'quantity'        => 1,
            'phone'           => '08091112233',
            'transaction_pin' => '1234',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', true);
        $response->assertJsonPath('data.api_reference', 'PS-EPN-NECO-001');
        $response->assertJsonCount(1, 'data.tokens');

        // 10000 - 1400 = 8600
        $this->user->wallet->refresh();
        $this->assertEquals(8600.00, $this->user->wallet->balance);

        $this->assertDatabaseHas('service_transactions', [
            'user_id'       => $this->user->id,
            'service_type'  => 'epin',
            'provider'      => 'neco',
            'amount'        => 1400.00,
            'status'        => 'success',
            'api_reference' => 'PS-EPN-NECO-001',
        ]);
    }

    public function test_web_exam_pin_purchase_refunds_on_payscribe_failure(): void
    {
        AppSetting::set('epins_api', 'payscribe');

        Http::fake([
            'https://api.payscribe.ng/api/v1/epins/vend' => Http::response([
                'status'      => false,
                'description' => 'Pin stock exhausted',
            ], 400),
        ]);

        $this->actingAs($this->user);

        $response = $this->postJson(route('services.epins.purchase'), [
            'exam_type_id'    => $this->waec->id,
            'quantity'        => 1,
            'phone'           => '08031112233',
            'transaction_pin' => '1234',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('refunded', true);

        // Wallet balance restored
        $this->user->wallet->refresh();
        $this->assertEquals(10000.00, $this->user->wallet->balance);

        $this->assertDatabaseHas('api_logs', [
            'service'  => 'epin',
            'provider' => 'payscribe',
            'success'  => false,
        ]);
    }

    public function test_api_exam_pin_purchase_refunds_on_payscribe_failure(): void
    {
        AppSetting::set('epins_api', 'payscribe');

        Http::fake([
            'https://api.payscribe.ng/api/v1/epins/vend' => Http::response([
                'status'  => false,
                'message' => 'Provider error',
            ], 200),
        ]);

        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/v1/bills/exam-pins/purchase', [
            'exam_type_id'    => $this->neco->id,
            'quantity'        => 1,
            'phone'           => '08091112233',
            'transaction_pin' => '1234',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('status', false);

        $this->user->wallet->refresh();
        $this->assertEquals(10000.00, $this->user->wallet->balance);
    }

    public function test_api_exam_pin_handles_non_json_string_response_without_type_error(): void
    {
        AppSetting::set('epins_api', 'payscribe');

        Http::fake([
            'https://api.payscribe.ng/api/v1/epins/vend' => Http::response('', 500, ['Content-Type' => 'text/html']),
        ]);

        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/v1/bills/exam-pins/purchase', [
            'exam_type_id'    => $this->neco->id,
            'quantity'        => 1,
            'phone'           => '08091112233',
            'transaction_pin' => '1234',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('status', false);

        // Wallet balance refunded cleanly
        $this->user->wallet->refresh();
        $this->assertEquals(10000.00, $this->user->wallet->balance);

        // Service transaction recorded as refunded
        $this->assertDatabaseHas('service_transactions', [
            'user_id'      => $this->user->id,
            'service_type' => 'epin',
            'provider'     => 'neco',
            'status'       => 'refunded',
        ]);

        // API log recorded with failure, no PHP crash
        $this->assertDatabaseHas('api_logs', [
            'service'  => 'epin',
            'provider' => 'payscribe',
            'success'  => false,
        ]);
    }

    public function test_api_exam_pin_extracts_pins_from_payscribe_pins_array(): void
    {
        AppSetting::set('epins_api', 'payscribe');

        Http::fake([
            'https://api.payscribe.ng/api/v1/epins/vend' => Http::response([
                'status'      => true,
                'description' => 'Successful',
                'data'        => [
                    'reference' => 'PS-EPIN-NECO-777',
                    'pins'      => [
                        [
                            'pin'    => 'PIN-8877665544',
                            'serial' => 'SER-112233',
                        ],
                    ],
                ],
            ], 200),
        ]);

        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/v1/bills/exam-pins/purchase', [
            'exam_type_id'    => $this->neco->id,
            'quantity'        => 1,
            'phone'           => '08091112233',
            'transaction_pin' => '1234',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', true);
        $response->assertJsonPath('data.tokens.0.pin', 'PIN-8877665544');
        $response->assertJsonPath('data.tokens.0.serial', 'SER-112233');
    }

    public function test_api_exam_pin_purchase_via_direct_endpoint_alias(): void
    {
        AppSetting::set('epins_api', 'payscribe');

        Http::fake([
            'https://api.payscribe.ng/api/v1/epins/vend' => Http::response([
                'status'      => true,
                'description' => 'Successful',
                'data'        => [
                    'reference' => 'PS-EPIN-DIRECT-001',
                    'pins'      => [
                        [
                            'pin'    => 'DIRECT-PIN-1234',
                            'serial' => 'DIRECT-SER-5678',
                        ],
                    ],
                ],
            ], 200),
        ]);

        Sanctum::actingAs($this->user);

        // Test POST /api/v1/exam-pins/purchase (direct alias without /bills/)
        $response = $this->postJson('/api/v1/exam-pins/purchase', [
            'exam_type_id'    => $this->neco->id,
            'quantity'        => 1,
            'phone'           => '08091112233',
            'transaction_pin' => '1234',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', true);
        $response->assertJsonPath('data.api_reference', 'PS-EPIN-DIRECT-001');
        $response->assertJsonPath('data.tokens.0.pin', 'DIRECT-PIN-1234');
    }

    public function test_api_exam_pin_types_direct_endpoint_alias(): void
    {
        Sanctum::actingAs($this->user);

        // Test GET /api/v1/exam-pins/types
        $resTypes = $this->getJson('/api/v1/exam-pins/types');
        $resTypes->assertStatus(200);
        $resTypes->assertJsonPath('status', true);

        // Test GET /api/v1/exam-pins
        $resBase = $this->getJson('/api/v1/exam-pins');
        $resBase->assertStatus(200);
        $resBase->assertJsonPath('status', true);
    }

    public function test_admin_api_settings_includes_payscribe_in_epins_providers(): void
    {
        $admin = User::factory()->create([
            'is_admin'          => true,
            'phone_verified_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.settings.api'));

        $response->assertStatus(200);
        $response->assertViewHas('epinsProviders', function ($providers) {
            return in_array('payscribe', $providers);
        });
    }

    public function test_payscribe_message_details_epins_response_and_individual_pdf_download(): void
    {
        AppSetting::set('epins_api', 'payscribe');

        // Exact Payscribe NECO response shape reported in production
        Http::fake([
            'https://api.payscribe.ng/api/v1/epins/vend' => Http::response([
                'status'      => true,
                'description' => 'ePin transaction successful',
                'message'     => [
                    'details' => [
                        'trans_id'           => '8bbabfca-e9b3-46c3-8338-f456d3cfa1c4',
                        'transaction_status' => 'success',
                        'ref'                => 'PIN20261215161951KMI2RUWE',
                        'qty'                => 2,
                        'amount'             => 4400,
                        'discount'           => 0,
                        'total_charge'       => 4400,
                        'title'              => 'NECO Result Checker',
                        'epins'              => [
                            [
                                'name'   => 'NECO Result Checker',
                                'pin'    => '737838241222',
                                'serial' => '',
                            ],
                            [
                                'name'   => 'NECO Result Checker',
                                'pin'    => '998811223344',
                                'serial' => 'NECO-SER-02',
                            ],
                        ],
                    ],
                ],
                'status_code' => 200,
            ], 200),
        ]);

        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/v1/bills/exam-pins/purchase', [
            'exam_type_id'    => $this->neco->id,
            'quantity'        => 2,
            'phone'           => '08091112233',
            'transaction_pin' => '1234',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', true);
        $response->assertJsonPath('data.api_reference', '8bbabfca-e9b3-46c3-8338-f456d3cfa1c4');
        $response->assertJsonCount(2, 'data.tokens');
        $response->assertJsonPath('data.tokens.0.pin', '737838241222');
        $response->assertJsonPath('data.tokens.1.pin', '998811223344');

        $reference = $response->json('data.reference');

        // Also confirm legacy saved records with pins: [] + message.details.epins extract properly
        $legacyTx = \App\Models\ServiceTransaction::where('reference', $reference)->firstOrFail();
        $apiResp = $legacyTx->api_response;
        $apiResp['pins'] = [];
        $apiResp['tokens'] = [];
        $legacyTx->update(['api_response' => $apiResp]);

        $extracted = \App\Services\ExamPinA4PdfService::extractNormalizedPins($legacyTx->fresh());
        $this->assertCount(2, $extracted);
        $this->assertSame('737838241222', $extracted[0]['pin']);
        $this->assertSame('998811223344', $extracted[1]['pin']);

        // Individual PDF download by reference & pin_index should return valid PDF without "No exam pins found"
        $pdfResp = $this->actingAs($this->user)->get(route('services.epins.download-pdf', [
            'reference' => $reference,
            'pin_index' => 1,
        ]));
        $pdfResp->assertStatus(200);
        $this->assertStringStartsWith('%PDF-', $pdfResp->getContent());
        $this->assertStringNotContainsString('No exam pins found', $pdfResp->getContent());
    }

    public function test_per_exam_type_api_override_and_fallback_routing_on_web_and_api(): void
    {
        $this->user->wallet->update(['balance' => 25000.00]);

        AppSetting::set('epins_api', 'vtpass');
        AppSetting::set('epins_api_waec', 'payscribe');
        AppSetting::set('epins_api_neco', '');
        AppSetting::set('vtpass_api_key', 'test_vtpass_api_key');
        AppSetting::set('vtpass_secret_key', 'test_vtpass_secret_key');
        config([
            'services.vtpass.base_url'   => 'https://sandbox.vtpass.com',
            'services.vtpass.api_key'    => 'test_vtpass_api_key',
            'services.vtpass.secret_key' => 'test_vtpass_secret_key',
        ]);

        Http::fake([
            'https://api.payscribe.ng/api/v1/epins/vend' => Http::response([
                'status' => true,
                'data'   => [
                    'trans_id' => 'PS-OVERRIDE-1',
                    'cards'    => [
                        ['pin' => '111122223333', 'serial' => 'PS-SER-1'],
                    ],
                ],
            ], 200),
            '*/api/pay' => Http::response([
                'code'    => '000',
                'content' => [
                    'transactions' => [
                        'transactionId' => 'VTP-FALLBACK-1',
                        'token'         => '444455556666',
                    ],
                ],
                'cards' => [
                    ['pin' => '444455556666', 'serialnumber' => 'VTP-SER-1'],
                ],
            ], 200),
        ]);

        // 1. Web: WAEC overrides to Payscribe, NECO falls back to VTPass
        $this->actingAs($this->user);

        $this->postJson(route('services.epins.purchase'), [
            'exam_type_id'    => $this->waec->id,
            'quantity'        => 1,
            'phone'           => '08031112233',
            'transaction_pin' => '1234',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $this->postJson(route('services.epins.purchase'), [
            'exam_type_id'    => $this->neco->id,
            'quantity'        => 1,
            'phone'           => '08031112233',
            'transaction_pin' => '1234',
        ])->assertStatus(200)->assertJsonPath('success', true);

        // 2. Mobile API: WAEC overrides to Payscribe, NECO falls back to VTPass
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/bills/exam-pins/purchase', [
            'exam_type_id'    => $this->waec->id,
            'quantity'        => 1,
            'phone'           => '08031112233',
            'transaction_pin' => '1234',
        ])->assertStatus(200)->assertJsonPath('status', true);

        $this->postJson('/api/v1/bills/exam-pins/purchase', [
            'exam_type_id'    => $this->neco->id,
            'quantity'        => 1,
            'phone'           => '08031112233',
            'transaction_pin' => '1234',
        ])->assertStatus(200)->assertJsonPath('status', true);

        Http::assertSentCount(4);

        $recorded = Http::recorded();
        $this->assertStringContainsString('api.payscribe.ng/api/v1/epins/vend', $recorded[0][0]->url());
        $this->assertStringContainsString('/api/pay', $recorded[1][0]->url());
        $this->assertStringContainsString('api.payscribe.ng/api/v1/epins/vend', $recorded[2][0]->url());
        $this->assertStringContainsString('/api/pay', $recorded[3][0]->url());
    }
}
