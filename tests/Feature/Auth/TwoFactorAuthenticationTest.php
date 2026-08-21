<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\TwoFactorAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_start_enabling_two_factor_authentication(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $component = Volt::test('profile.two-factor-authentication-form')
            ->call('startEnabling')
            ->assertSet('enabling', true);

        $component->assertSee($component->get('manualSecret'));

        $this->assertNotNull($user->fresh()->two_factor_secret);
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
        $this->assertFalse($user->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_confirming_with_an_invalid_code_fails(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('profile.two-factor-authentication-form')
            ->call('startEnabling')
            ->set('confirmationCode', '000000')
            ->call('confirmTwoFactorAuthentication')
            ->assertHasErrors('confirmationCode');

        $this->assertFalse($user->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_confirming_with_a_valid_code_enables_two_factor_and_returns_recovery_codes(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $component = Volt::test('profile.two-factor-authentication-form')
            ->call('startEnabling');

        $secret = $user->fresh()->two_factor_secret;
        $validCode = app(\PragmaRX\Google2FA\Google2FA::class)->getCurrentOtp($secret);

        $component
            ->set('confirmationCode', $validCode)
            ->call('confirmTwoFactorAuthentication')
            ->assertHasNoErrors()
            ->assertSet('enabling', false);

        $user->refresh();
        $this->assertTrue($user->hasEnabledTwoFactorAuthentication());
        $this->assertCount(8, $user->two_factor_recovery_codes);
        $this->assertCount(8, $component->get('recoveryCodes'));
    }

    public function test_a_user_can_regenerate_recovery_codes_once_enabled(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567',
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => ['AAAA-AAAA'],
        ]);
        $this->actingAs($user);

        $component = Volt::test('profile.two-factor-authentication-form')
            ->call('regenerateRecoveryCodes');

        $newCodes = $user->fresh()->two_factor_recovery_codes;
        $this->assertCount(8, $newCodes);
        $this->assertNotSame(['AAAA-AAAA'], $newCodes);
        $this->assertCount(8, $component->get('recoveryCodes'));
    }

    public function test_disabling_requires_the_correct_password(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567',
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => ['AAAA-AAAA'],
        ]);
        $this->actingAs($user);

        Volt::test('profile.two-factor-authentication-form')
            ->set('disablePassword', 'wrong-password')
            ->call('confirmDisable')
            ->assertHasErrors('disablePassword');

        $this->assertTrue($user->fresh()->hasEnabledTwoFactorAuthentication());

        Volt::test('profile.two-factor-authentication-form')
            ->set('disablePassword', 'password')
            ->call('confirmDisable')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
    }

    public function test_the_challenge_page_redirects_to_login_without_a_pending_session(): void
    {
        Volt::test('pages.auth.two-factor-challenge')
            ->assertRedirect(route('login'));
    }

    public function test_a_valid_authentication_code_completes_the_login(): void
    {
        $secret = app(TwoFactorAuthenticator::class)->generateSecretKey();
        $user = User::factory()->create([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);
        session(['login.id' => $user->id, 'login.remember' => false]);

        $validCode = app(\PragmaRX\Google2FA\Google2FA::class)->getCurrentOtp($secret);

        Volt::test('pages.auth.two-factor-challenge')
            ->set('code', $validCode)
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertRedirect(route('drive.index', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('login.id'));
    }

    public function test_an_invalid_authentication_code_does_not_log_the_user_in(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567',
            'two_factor_confirmed_at' => now(),
        ]);
        session(['login.id' => $user->id]);

        Volt::test('pages.auth.two-factor-challenge')
            ->set('code', '000000')
            ->call('authenticate')
            ->assertHasErrors('code');

        $this->assertGuest();
    }

    public function test_a_valid_recovery_code_completes_the_login_and_is_consumed(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567',
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => ['ABCD1-EFGH2'],
        ]);
        session(['login.id' => $user->id]);

        Volt::test('pages.auth.two-factor-challenge')
            ->call('toggleRecoveryCode')
            ->set('code', 'abcd1-efgh2')
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertRedirect(route('drive.index', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertSame([], $user->fresh()->two_factor_recovery_codes);
    }

    public function test_a_used_recovery_code_cannot_be_reused(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567',
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => ['ABCD1-EFGH2'],
        ]);

        $this->assertTrue($user->consumeTwoFactorRecoveryCode('ABCD1-EFGH2'));
        $this->assertFalse($user->fresh()->consumeTwoFactorRecoveryCode('ABCD1-EFGH2'));
    }
}
