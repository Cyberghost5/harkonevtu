<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\FundingRequest;
use App\Models\GeminiConversation;
use App\Models\ServiceTransaction;
use App\Models\User;
use App\Services\GeminiSystemToolsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiAssistantTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $staffAdmin;
    protected User $regularUser;

    protected function setUp(): void
    {
        parent::setUp();

        AppSetting::set('email_verification', '0');
        AppSetting::set('otp_verification', '0');

        $this->superAdmin = User::factory()->create([
            'name'           => 'Chief SuperAdmin',
            'username'       => 'superchief',
            'is_admin'       => true,
            'is_super_admin' => true,
            'is_active'      => true,
        ]);

        $this->staffAdmin = User::factory()->create([
            'name'           => 'Staff Admin',
            'username'       => 'staffadmin',
            'is_admin'       => true,
            'is_super_admin' => false,
            'is_active'      => true,
        ]);

        $this->regularUser = User::factory()->create([
            'name'           => 'Customer One',
            'username'       => 'custone',
            'phone'          => '08030001111',
            'is_admin'       => false,
            'is_super_admin' => false,
            'is_active'      => true,
        ]);
        $this->regularUser->wallet()->create([
            'balance'      => 2500.00,
            'total_funded' => 5000.00,
            'total_spent'  => 2500.00,
        ]);
    }

    public function test_only_super_admin_can_access_gemini_routes_and_launcher(): void
    {
        $this->actingAs($this->regularUser)
            ->get(route('admin.gemini'))
            ->assertStatus(403);

        $this->actingAs($this->staffAdmin)
            ->get(route('admin.gemini'))
            ->assertStatus(403);

        $this->actingAs($this->staffAdmin)
            ->postJson(route('admin.gemini.ask'), ['prompt' => 'Hello'])
            ->assertStatus(403);

        $this->actingAs($this->staffAdmin)
            ->get(route('admin.dashboard'))
            ->assertStatus(200)
            ->assertDontSee('openGeminiDrawer()', false);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.gemini'))
            ->assertStatus(200)
            ->assertSee('Hello, Chief')
            ->assertSee('openGeminiDrawer()', false);
    }

    public function test_super_admin_can_configure_gemini_key_without_wiping_on_blank_save(): void
    {
        $this->actingAs($this->superAdmin);

        $this->post(route('admin.settings.api-keys.update'), [
            'gemini_status'  => '1',
            'gemini_api_key' => 'AIzaTestSecretKey123',
            'gemini_model'   => 'gemini-4-neon',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('AIzaTestSecretKey123', AppSetting::get('gemini_api_key'));
        $this->assertSame('gemini-4-neon', AppSetting::get('gemini_model'));
        $this->assertSame('1', AppSetting::get('gemini_status'));

        // Saving API keys again with empty gemini_api_key preserves the stored key
        $this->post(route('admin.settings.api-keys.update'), [
            'gemini_status'  => '1',
            'gemini_api_key' => '',
            'gemini_model'   => 'gemini-helium',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('AIzaTestSecretKey123', AppSetting::get('gemini_api_key'));
        $this->assertSame('gemini-helium', AppSetting::get('gemini_model'));

        $expectedAiTitle = (view()->shared('siteName') ?: config('app.name', 'PayPulse')) . ' AI';

        $this->get(route('admin.settings.api-keys'))
            ->assertStatus(200)
            ->assertSee($expectedAiTitle)
            ->assertSee('API Key Configured')
            ->assertDontSee('Google Gemini AI')
            ->assertDontSee('Google AI Studio')
            ->assertDontSee('AIzaTestSecretKey123');

        $this->get(route('admin.gemini'))
            ->assertStatus(200)
            ->assertSee($expectedAiTitle)
            ->assertSee('Ask ' . $expectedAiTitle)
            ->assertDontSee('Gemini Helium')
            ->assertDontSee('Ask Gemini anything');
    }

    public function test_super_admin_can_ask_gemini_with_function_calling_and_persist_history(): void
    {
        AppSetting::set('gemini_api_key', 'AIzaTestKey');
        AppSetting::set('gemini_status', '1');
        AppSetting::set('gemini_model', 'gemini-helium');

        ServiceTransaction::create([
            'user_id'      => $this->regularUser->id,
            'service_type' => 'data',
            'provider'     => 'mtn',
            'recipient'    => '08030001111',
            'amount'       => 1200.00,
            'status'       => 'success',
            'reference'    => 'DATA_TEST_001',
        ]);

        FundingRequest::create([
            'user_id'        => $this->regularUser->id,
            'amount'         => 5000.00,
            'bank_reference' => 'BNK_REF_99',
            'status'         => 'pending',
        ]);

        $turn = 0;
        Http::fake(function (Request $request) use (&$turn) {
            $turn++;
            if ($turn === 1) {
                return Http::response([
                    'id'     => 'int_step_1',
                    'status' => 'requires_action',
                    'steps'  => [
                        [
                            'type'      => 'function_call',
                            'id'        => 'fc_1',
                            'name'      => 'get_platform_summary',
                            'arguments' => ['period' => 'today'],
                        ],
                    ],
                ], 200);
            }

            if ($turn === 2) {
                return Http::response([
                    'id'     => 'int_step_2',
                    'status' => 'completed',
                    'steps'  => [
                        [
                            'type'    => 'model_output',
                            'content' => [
                                ['type' => 'text', 'text' => "Today's revenue is **₦1,200.00** with **1** pending funding request."],
                            ],
                        ],
                    ],
                    'usage' => ['total_tokens' => 140],
                ], 200);
            }

            return Http::response([
                'id'     => 'int_step_3',
                'status' => 'completed',
                'steps'  => [
                    [
                        'type'    => 'model_output',
                        'content' => [
                            ['type' => 'text', 'text' => 'Follow-up confirmed cleanly.'],
                        ],
                    ],
                ],
            ], 200);
        });

        $this->actingAs($this->superAdmin);

        $res = $this->postJson(route('admin.gemini.ask'), [
            'prompt' => "What is today's revenue and pending funding?",
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('assistant_message.tools_used.0', 'get_platform_summary');

        $convId = $res->json('conversation.id');
        $this->assertNotNull($convId);

        $conv = GeminiConversation::findOrFail($convId);
        $this->assertSame('int_step_2', $conv->last_interaction_id);
        $this->assertCount(2, $conv->messages);

        // Follow-up turn sends previous_interaction_id
        $followUp = $this->postJson(route('admin.gemini.ask'), [
            'conversation_id' => $convId,
            'prompt'          => 'Thanks!',
        ]);
        $followUp->assertStatus(200)
            ->assertJsonPath('assistant_message.content', 'Follow-up confirmed cleanly.');

        $recorded = Http::recorded();
        $this->assertCount(3, $recorded);
        $this->assertSame('AIzaTestKey', $recorded[0][0]->header('x-goog-api-key')[0] ?? null);
        $this->assertSame('int_step_1', $recorded[1][0]['previous_interaction_id'] ?? null);
        $this->assertSame('function_result', $recorded[1][0]['input'][0]['type'] ?? null);
        $this->assertSame('fc_1', $recorded[1][0]['input'][0]['call_id'] ?? null);
        $this->assertStringContainsString('1200', $recorded[1][0]['input'][0]['result'][0]['text'] ?? '');
        $this->assertSame('int_step_2', $recorded[2][0]['previous_interaction_id'] ?? null);

        // Rename & delete conversation
        $this->patchJson(route('admin.gemini.rename', $conv), ['title' => 'Daily Revenue Check'])
            ->assertStatus(200)
            ->assertJsonPath('title', 'Daily Revenue Check');

        $this->deleteJson(route('admin.gemini.destroy', $conv))
            ->assertStatus(200);

        $this->assertDatabaseMissing('gemini_conversations', ['id' => $convId]);
    }

    public function test_readonly_sql_tool_enforces_strict_read_only_and_redacts_secrets(): void
    {
        AppSetting::set('vtpass_secret_key', 'top_secret_vtpass');
        AppSetting::set('site_name', 'DakeVentures');

        $tools = new GeminiSystemToolsService();

        // Allowed SELECT query
        $ok = $tools->execute('run_readonly_database_query', [
            'sql' => 'SELECT id, username, user_type FROM users ORDER BY id ASC LIMIT 10',
        ]);
        $this->assertArrayHasKey('rows', $ok);
        $this->assertGreaterThanOrEqual(3, $ok['row_count']);

        // Redacts secret keys from app_settings
        $settingsQuery = $tools->execute('run_readonly_database_query', [
            'sql' => "SELECT `key`, `value` FROM app_settings WHERE `key` IN ('vtpass_secret_key', 'site_name')",
        ]);
        $rowsByKey = collect($settingsQuery['rows'] ?? [])->keyBy('key');
        $this->assertSame('[REDACTED]', $rowsByKey['vtpass_secret_key']['value'] ?? null);
        $this->assertSame('DakeVentures', $rowsByKey['site_name']['value'] ?? null);

        // Blocks DML / DDL / stacked queries / restricted columns & tables
        $blockedQueries = [
            'DELETE FROM users',
            'UPDATE users SET is_admin = 1',
            'DROP TABLE users',
            'SELECT * FROM users; DELETE FROM users',
            'SELECT password, transaction_pin FROM users',
            'SELECT * FROM personal_access_tokens',
        ];

        foreach ($blockedQueries as $badSql) {
            $res = $tools->execute('run_readonly_database_query', ['sql' => $badSql]);
            $this->assertArrayHasKey('error', $res, "Expected SQL to be blocked: {$badSql}");
        }
    }

    public function test_all_specialized_system_tools_execute_without_errors(): void
    {
        $tools = new GeminiSystemToolsService();

        $summary = $tools->execute('get_platform_summary', ['period' => 'today']);
        $this->assertArrayHasKey('transactions', $summary);

        $users = $tools->execute('search_users', ['query' => 'Customer']);
        $this->assertGreaterThanOrEqual(1, $users['count']);

        $details = $tools->execute('get_user_details', ['identifier' => (string) $this->regularUser->id]);
        $this->assertTrue($details['found']);
        $this->assertSame(0, $details['profile']['referred_count']);

        $txs = $tools->execute('search_service_transactions', ['status' => 'success']);
        $this->assertArrayHasKey('transactions', $txs);

        $walletTxs = $tools->execute('search_wallet_transactions', ['type' => 'credit']);
        $this->assertArrayHasKey('transactions', $walletTxs);

        $funding = $tools->execute('query_funding_and_a2c', ['kind' => 'both']);
        $this->assertArrayHasKey('funding_requests', $funding);

        $apiLogs = $tools->execute('query_api_logs', []);
        $this->assertArrayHasKey('logs', $apiLogs);

        $catalog = $tools->execute('query_catalog_and_pricing', ['module' => 'all_summary']);
        $this->assertArrayHasKey('exam_pin_types', $catalog);

        $comms = $tools->execute('query_communications_and_logs', ['module' => 'login_logs']);
        $this->assertArrayHasKey('items', $comms);

        $config = $tools->execute('get_system_config_summary', []);
        $this->assertArrayHasKey('settings', $config);

        $schema = $tools->execute('list_database_schema', []);
        $this->assertContains('users', $schema['tables']);
    }
}
