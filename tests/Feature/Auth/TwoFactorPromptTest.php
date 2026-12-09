<?php

namespace Tests\Feature\Auth;

use App\Livewire\Admin\Users;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class TwoFactorPromptTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_first_sign_in_asks_for_a_new_password_then_offers_two_factor(): void
    {
        $user = User::factory()->create(['last_login_at' => null]);

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', 'password')
            ->call('login');

        $this->assertTrue($user->fresh()->must_change_password);
        $this->get(route('drive.index'))->assertRedirect(route('profile').'#security');

        // No reminder while the password still has to be changed.
        Volt::actingAs($user->fresh())->test('layout.two-factor-prompt')->assertSet('show', false);

        $user->forceFill(['must_change_password' => false])->save();

        Volt::actingAs($user->fresh())->test('layout.two-factor-prompt')
            ->assertSet('show', true)
            ->assertSee('Protect your account with Google Authenticator');
    }

    public function test_later_sign_ins_do_not_ask_for_a_new_password(): void
    {
        $user = User::factory()->create(['last_login_at' => now()->subDay()]);

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', 'password')
            ->call('login');

        $this->assertFalse($user->fresh()->must_change_password);
    }

    public function test_remind_me_later_brings_the_window_back_after_a_few_days(): void
    {
        $user = User::factory()->create();

        Volt::actingAs($user)->test('layout.two-factor-prompt')->assertSet('show', true)->call('remindLater')->assertSet('show', false);
        $this->assertNotNull($user->fresh()->two_factor_prompted_at);

        $this->travel(2)->days();
        Volt::actingAs($user->fresh())->test('layout.two-factor-prompt')->assertSet('show', false);

        $this->travel(2)->days();
        Volt::actingAs($user->fresh())->test('layout.two-factor-prompt')->assertSet('show', true);
    }

    public function test_people_with_two_factor_are_never_reminded(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['two_factor_secret' => 'SECRET', 'two_factor_confirmed_at' => now()])->save();

        Volt::actingAs($user)->test('layout.two-factor-prompt')->assertSet('show', false);
    }

    public function test_set_it_up_now_opens_the_setup_steps(): void
    {
        $user = User::factory()->create();

        Volt::actingAs($user)->test('layout.two-factor-prompt')
            ->call('setUp')
            ->assertRedirect(route('profile', ['setup' => 'two-factor']).'#security');

        $this->actingAs($user->fresh())
            ->get(route('profile', ['setup' => 'two-factor']))
            ->assertOk()
            ->assertSee('Install Google Authenticator on your phone')
            ->assertSee('Scan this QR code with the app')
            ->assertSee('Enter the 6-digit code from the app');

        $this->assertNotNull($user->fresh()->two_factor_secret);
    }

    public function test_the_security_section_recommends_two_factor_until_it_is_on(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test('profile.two-factor-authentication-form')
            ->assertSee('Recommended: turn on two-step sign-in')
            ->call('startEnabling')
            ->assertSee('Install Google Authenticator on your phone');
    }

    public function test_new_users_from_the_admin_page_must_choose_their_own_password(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(Users::class)
            ->call('openCreate')
            ->set('name', 'New Person')
            ->set('email', 'new@example.com')
            ->set('password', 'password123')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(User::where('email', 'new@example.com')->sole()->must_change_password);
    }
}
