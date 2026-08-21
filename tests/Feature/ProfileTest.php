<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/profile');

        $response
            ->assertOk()
            ->assertSeeVolt('profile.update-profile-information-form')
            ->assertSeeVolt('profile.update-password-form')
            ->assertSeeVolt('profile.delete-user-form');
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Volt::test('profile.update-profile-information-form')
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->call('updateProfileInformation');

        $component
            ->assertHasNoErrors()
            ->assertNoRedirect();

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Volt::test('profile.update-profile-information-form')
            ->set('name', 'Test User')
            ->set('email', $user->email)
            ->call('updateProfileInformation');

        $component
            ->assertHasNoErrors()
            ->assertNoRedirect();

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Volt::test('profile.delete-user-form')
            ->set('password', 'password')
            ->call('deleteUser');

        $component
            ->assertHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Volt::test('profile.delete-user-form')
            ->set('password', 'wrong-password')
            ->call('deleteUser');

        $component
            ->assertHasErrors('password')
            ->assertNoRedirect();

        $this->assertNotNull($user->fresh());
    }

    public function test_profile_information_can_include_job_title_department_and_phone(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Volt::test('profile.update-profile-information-form')
            ->set('name', $user->name)
            ->set('email', $user->email)
            ->set('job_title', 'Compliance Officer')
            ->set('department', 'Finance')
            ->set('phone', '+1 555 123 4567')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertSame('Compliance Officer', $user->job_title);
        $this->assertSame('Finance', $user->department);
        $this->assertSame('+1 555 123 4567', $user->phone);
    }

    public function test_a_user_can_upload_and_remove_an_avatar(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $this->actingAs($user);

        $file = UploadedFile::fake()->image('avatar.jpg', 200, 200);

        Volt::test('profile.update-avatar-form')
            ->set('avatar', $file)
            ->call('updateAvatar')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertNotNull($user->avatar);
        Storage::disk('public')->assertExists($user->avatar);
        $oldPath = $user->avatar;

        Volt::test('profile.update-avatar-form')
            ->call('removeAvatar');

        $this->assertNull($user->fresh()->avatar);
        Storage::disk('public')->assertMissing($oldPath);
    }

    public function test_uploading_a_new_avatar_replaces_the_old_file(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('profile.update-avatar-form')
            ->set('avatar', UploadedFile::fake()->image('first.jpg'))
            ->call('updateAvatar');

        $firstPath = $user->fresh()->avatar;

        Volt::test('profile.update-avatar-form')
            ->set('avatar', UploadedFile::fake()->image('second.jpg'))
            ->call('updateAvatar');

        $secondPath = $user->fresh()->avatar;

        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);
    }

    public function test_user_initials_fall_back_correctly(): void
    {
        $this->assertSame('JD', (new User(['name' => 'Jane Doe']))->initials());
        $this->assertSame('A', (new User(['name' => 'alice']))->initials());
    }

    public function test_last_login_at_is_recorded_on_login(): void
    {
        $user = User::factory()->create();
        $this->assertNull($user->last_login_at);

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', 'password')
            ->call('login');

        $this->assertNotNull($user->fresh()->last_login_at);
    }
}
