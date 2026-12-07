<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\NetworkAirtime;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NineMobileEvcAirtimeIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected NetworkAirtime $etisalat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'transaction_pin' => bcrypt('1234'),
            'phone_verified_at' => now(),
        ]);
        $this->user->wallet()->create(['balance' => 2000.00]);

        $this->etisalat = NetworkAirtime::updateOrCreate(
            ['network_key' => 'etisalat'],
            [
                'name' => '9Mobile',
                'vtpass_id' => 'etisalat',
                'enabled' => true,
            ]
        );

        AppSetting::set('nine_mobile_evc_username', 'evcuser');
        AppSetting::set('nine_mobile_evc_password', 'secret');
    }

    public function test_web_9mobile_airtime_purchase_routes_to_evc_soap_sandbox_success(): void
    {
        AppSetting::set('airtime_net_etisalat', 'nine_mobile_evc');
        AppSetting::set('nine_mobile_evc_mode', 'sandbox');

        $this->actingAs($this->user);

        $response = $this->postJson(route('services.airtime.purchase'), [
            'network' => 'etisalat',
            'amount' => 500,
            'phone' => '08091112233',
            'transaction_pin' => '1234',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);

        $this->user->wallet->refresh();
        $this->assertEquals(1500.00, $this->user->wallet->balance);

        $this->assertDatabaseHas('service_transactions', [
            'user_id' => $this->user->id,
            'service_type' => 'airtime',
            'provider' => 'etisalat',
            'recipient' => '08091112233',
            'amount' => 500.00,
            'status' => 'success',
        ]);

        $this->assertDatabaseHas('api_logs', [
            'service' => 'airtime',
            'provider' => 'nine_mobile_evc',
            'success' => true,
        ]);
    }

    public function test_api_v1_9mobile_airtime_purchase_routes_to_evc_soap_sandbox_success(): void
    {
        AppSetting::set('airtime_net_etisalat', 'nine_mobile_evc');
        AppSetting::set('nine_mobile_evc_mode', 'sandbox');

        $token = $this->user->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/airtime/purchase', [
                'network' => 'etisalat',
                'amount' => 200,
                'phone' => '08095556677',
                'pin' => '1234',
            ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', true);

        $this->user->wallet->refresh();
        $this->assertEquals(1800.00, $this->user->wallet->balance);

        $this->assertDatabaseHas('api_logs', [
            'service' => 'airtime',
            'provider' => 'nine_mobile_evc',
            'success' => true,
        ]);
    }

    public function test_9mobile_airtime_purchase_routes_to_evc_soap_sandbox_failure_and_refunds(): void
    {
        AppSetting::set('airtime_net_etisalat', 'nine_mobile_evc');
        AppSetting::set('nine_mobile_evc_mode', 'sandbox');

        $this->actingAs($this->user);

        // Phone number containing '9999' triggers simulated mock failure
        $response = $this->postJson(route('services.airtime.purchase'), [
            'network' => 'etisalat',
            'amount' => 500,
            'phone' => '08099992233',
            'transaction_pin' => '1234',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('refunded', true);

        $this->user->wallet->refresh();
        $this->assertEquals(2000.00, $this->user->wallet->balance);

        $this->assertDatabaseMissing('service_transactions', [
            'user_id' => $this->user->id,
            'service_type' => 'airtime',
        ]);

        $this->assertDatabaseHas('api_logs', [
            'service' => 'airtime',
            'provider' => 'nine_mobile_evc',
            'success' => false,
        ]);
    }

    public function test_9mobile_evc_formats_13_digit_msisdn_and_builds_aligned_soap_payload(): void
    {
        AppSetting::set('nine_mobile_evc_source_id', 'SRC123');
        AppSetting::set('nine_mobile_evc_channel_id', 'API');
        AppSetting::set('nine_mobile_evc_endpoint', 'http://10.12.18.102:40002/CommonDataModelProcessSoap');
        AppSetting::set('nine_mobile_evc_mode', 'live');

        \Illuminate\Support\Facades\Http::fake([
            'http://10.12.18.102:40002/CommonDataModelProcessSoap' => \Illuminate\Support\Facades\Http::response(
                '<?xml version="1.0" encoding="UTF-8"?>
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/">
  <soapenv:Body>
    <SDF_Data xmlns="http://sdf.cellc.net/commonDataModel">
      <header>
        <processTypeID>9999</processTypeID>
        <externalReference>REF-9MOB-1</externalReference>
      </header>
      <result>
        <statusCode>0</statusCode>
        <errorCode>0</errorCode>
        <errorDescription>Successful</errorDescription>
        <instanceId>INST-999</instanceId>
      </result>
    </SDF_Data>
  </soapenv:Body>
</soapenv:Envelope>',
                200
            ),
        ]);

        $service = new \App\Services\NineMobileEvcSoapService();
        $this->assertSame('2348091234567', $service->formatMsisdn('08091234567'));
        $this->assertSame('2348091234567', $service->formatMsisdn('+2348091234567'));
        $this->assertSame('2348091234567', $service->formatMsisdn('2348091234567'));

        $res = $service->vendAirtime('08091234567', 100, 'REF-9MOB-1');

        $this->assertTrue($res['success']);
        $this->assertSame('INST-999', $res['reference']);

        \Illuminate\Support\Facades\Http::assertSent(function (\Illuminate\Http\Client\Request $request) {
            $body = $request->body();
            return $request->url() === 'http://10.12.18.102:40002/CommonDataModelProcessSoap'
                && $request->header('SOAPAction')[0] === '"http://sdf.cellc.net/process"'
                && str_contains($body, '<SDF_Data xmlns="http://sdf.cellc.net/commonDataModel">')
                && str_contains($body, '<header>')
                && str_contains($body, '<processTypeID>9999</processTypeID>')
                && str_contains($body, '<externalReference>REF-9MOB-1</externalReference>')
                && str_contains($body, '<parameter name="RechargeType">001</parameter>')
                && str_contains($body, '<parameter name="MSISDN">2348091234567</parameter>')
                && str_contains($body, '<parameter name="Amount">10000</parameter>')
                && str_contains($body, '<parameter name="Channel_ID">API</parameter>')
                && !str_contains($body, '<ThirdPartyID>');
        });
    }
}
