<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AuthAndWalletHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        AppSetting::set('email_verification', '1');
        AppSetting::set('otp_verification', '0');
        AppSetting::set('referral_min_withdrawal', '500');
        AppSetting::set('agent_upgrade_fee', '5000');
    }

    public function test_referral_withdrawal_prevents_overdraw_and_double_withdrawal(): void
    {
        $user = User::factory()->create([
            'is_active'         => true,
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
            'transaction_pin'   => bcrypt('1234'),
        ]);
        $wallet = $user->wallet()->create([
            'balance'          => 100.00,
            'referral_balance' => 1000.00,
        ]);

        // Direct model guard throws if attempting to withdraw more than referral_balance
        $this->expectException(\RuntimeException::class);
        try {
            $wallet->withdrawReferral(1500.00);
        } finally {
            $wallet->refresh();
            $this->assertEquals(1000.00, (float) $wallet->referral_balance);
            $this->assertEquals(100.00, (float) $wallet->balance);
        }
    }

    public function test_web_and_api_referral_withdraw_transfer_once_and_reject_second_call(): void
    {
        $user = User::factory()->create([
            'is_active'         => true,
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
            'transaction_pin'   => bcrypt('1234'),
        ]);
        $wallet = $user->wallet()->create([
            'balance'          => 200.00,
            'referral_balance' => 750.00,
        ]);
        $token = $user->createToken('mobile')->plainTextToken;

        // First API withdraw succeeds
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/referrals/withdraw')
            ->assertStatus(200)
            ->assertJsonPath('status', true);

        $wallet->refresh();
        $this->assertEquals(0.00, (float) $wallet->referral_balance);
        $this->assertEquals(950.00, (float) $wallet->balance);

        // Second API withdraw fails because referral balance is zeroed cleanly
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/referrals/withdraw')
            ->assertStatus(422)
            ->assertJsonPath('status', false);

        // Web withdraw also sees empty referral balance cleanly
        $this->actingAs($user)
            ->post(route('referral.withdraw'))
            ->assertSessionHas('error');

        $this->assertEquals(950.00, (float) $wallet->fresh()->balance);
    }

    public function test_agent_upgrade_checks_balance_atomically_and_rejects_duplicate_upgrade(): void
    {
        $user = User::factory()->create([
            'is_active'         => true,
            'user_type'         => 'normal',
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
            'transaction_pin'   => bcrypt('1234'),
        ]);
        $wallet = $user->wallet()->create(['balance' => 6000.00]);

        $this->actingAs($user)
            ->post(route('settings.upgrade-agent'))
            ->assertRedirect(route('settings', ['tab' => 'profile']))
            ->assertSessionHas('success');

        $user->refresh();
        $wallet->refresh();
        $this->assertEquals('agent', $user->user_type);
        $this->assertEquals(1000.00, (float) $wallet->balance);

        // Calling upgrade again must not debit again
        $this->actingAs($user)
            ->post(route('settings.upgrade-agent'))
            ->assertSessionHas('error', 'You are already an Agent.');
        $this->assertEquals(1000.00, (float) $wallet->fresh()->balance);
    }

    public function test_api_otp_is_never_logged_and_invalidates_after_five_wrong_attempts(): void
    {
        $loggedMessages = [];
        Log::listen(function ($event) use (&$loggedMessages) {
            $loggedMessages[] = $event->message . ' ' . json_encode($event->context);
        });

        $this->postJson('/api/v1/auth/register', [
            'name'                  => 'OTP Test User',
            'email'                 => 'otptest@gmail.com',
            'phone'                 => '08055566677',
            'password'              => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ])->assertStatus(201);

        $user = User::where('email', 'otptest@gmail.com')->firstOrFail();
        $actualOtp = (string) Cache::get('api_email_otp_' . $user->id);
        $this->assertNotEmpty($actualOtp);

        // Wrong attempts 1..4 return 400
        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/v1/auth/verify-email-otp', [
                'email' => 'otptest@gmail.com',
                'otp'   => '00000' . $i,
            ])->assertStatus(400);
        }

        // Wrong attempt 5 invalidates the OTP and returns 429
        $this->postJson('/api/v1/auth/verify-email-otp', [
            'email' => 'otptest@gmail.com',
            'otp'   => '000005',
        ])->assertStatus(429);

        $this->assertNull(Cache::get('api_email_otp_' . $user->id));

        // Even submitting the real OTP afterward must fail because it was invalidated
        $this->postJson('/api/v1/auth/verify-email-otp', [
            'email' => 'otptest@gmail.com',
            'otp'   => $actualOtp,
        ])->assertStatus(400);

        // Verify the plaintext OTP never appeared in any log entry
        foreach ($loggedMessages as $entry) {
            $this->assertStringNotContainsString($actualOtp, $entry, 'Plaintext OTP leaked to logs!');
        }
    }
}
