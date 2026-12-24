<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Users;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class UserToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_can_be_searched_and_filtered(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Person', 'last_login_at' => now()]);
        User::factory()->create(['name' => 'Siti Quality', 'department' => 'Quality', 'role' => 'user', 'last_login_at' => now()]);
        User::factory()->create(['name' => 'Ali Finance', 'department' => 'Finance', 'role' => 'approver', 'last_login_at' => now()]);
        User::factory()->create(['name' => 'New Starter', 'last_login_at' => null]);
        User::factory()->create(['name' => 'Gone Away', 'suspended_at' => now(), 'last_login_at' => now()]);

        $names = fn ($component) => $component->instance()->users->pluck('name')->sort()->values()->all();

        $component = Livewire::actingAs($admin)->test(Users::class);
        $this->assertCount(5, $component->instance()->users);

        $this->assertSame(['Siti Quality'], $names($component->set('search', 'quality')));
        $this->assertSame(['Ali Finance'], $names($component->set('search', '')->set('roleFilter', 'approver')));
        $this->assertSame(['Gone Away'], $names($component->set('roleFilter', '')->set('statusFilter', 'suspended')));
        $this->assertSame(['New Starter'], $names($component->set('statusFilter', 'never')));

        $component->call('clearFilters')->assertSet('statusFilter', '');
        $this->assertCount(5, $component->instance()->users);
    }

    public function test_the_details_panel_shows_the_user(): void
    {
        $admin = User::factory()->admin()->create();
        $person = User::factory()->create(['name' => 'Siti Quality', 'job_title' => 'QA Executive', 'department' => 'Quality']);

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->call('viewUser', $person->id)
            ->assertSee(['QA Executive', 'Quality', 'Email a password reset link', 'Sign out of all devices'])
            ->call('closeUser')
            ->assertSet('viewingId', null);
    }

    public function test_an_admin_can_sign_someone_out_everywhere(): void
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->admin()->create();
        $person = User::factory()->create(['remember_token' => 'old-token']);
        foreach (['a', 'b'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $person->id, 'payload' => '', 'last_activity' => time()]);
        }
        DB::table('sessions')->insert(['id' => 'c', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => time()]);

        Livewire::actingAs($admin)->test(Users::class)->call('viewUser', $person->id)->call('signOutEverywhere', $person->id);

        $this->assertSame(0, DB::table('sessions')->where('user_id', $person->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $admin->id)->count());
        $this->assertNotSame('old-token', $person->fresh()->remember_token);
    }

    public function test_an_admin_can_reset_someones_two_factor_login(): void
    {
        $admin = User::factory()->admin()->create();
        $person = User::factory()->create();
        $person->forceFill(['two_factor_secret' => 'SECRET', 'two_factor_recovery_codes' => ['a'], 'two_factor_confirmed_at' => now()])->save();

        Livewire::actingAs($admin)->test(Users::class)->call('resetTwoFactor', $person->id);

        $this->assertFalse($person->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_an_admin_can_email_a_password_reset_link(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $person = User::factory()->create();

        Livewire::actingAs($admin)->test(Users::class)->call('viewUser', $person->id)->call('sendPasswordReset', $person->id)
            ->assertSee('A password reset link was emailed');

        Notification::assertSentTo($person, ResetPassword::class);
    }

    public function test_a_temporary_password_must_be_changed_before_using_the_app(): void
    {
        $admin = User::factory()->admin()->create();
        $person = User::factory()->create();

        $component = Livewire::actingAs($admin)->test(Users::class)->call('viewUser', $person->id)->call('createTemporaryPassword', $person->id);
        $temporary = $component->get('temporaryPassword');
        $component->assertSee($temporary);

        $person->refresh();
        $this->assertTrue(Hash::check($temporary, $person->password));
        $this->assertTrue($person->must_change_password);

        $this->actingAs($person);
        $this->get(route('drive.index'))->assertRedirect(route('profile').'#security');
        $this->get(route('profile'))->assertOk()->assertSee('Choose your own password to continue');

        Livewire::actingAs($person)
            ->test('profile.update-password-form')
            ->set('current_password', $temporary)
            ->set('password', 'my-own-new-password-9')
            ->set('password_confirmation', 'my-own-new-password-9')
            ->call('updatePassword')
            ->assertHasNoErrors();

        $this->assertFalse($person->fresh()->must_change_password);
        $this->get(route('drive.index'))->assertOk();
    }

    public function test_an_admin_cannot_use_the_tools_on_a_superadmin(): void
    {
        $admin = User::factory()->admin()->create();
        $super = User::factory()->superadmin()->create();

        foreach (['signOutEverywhere', 'resetTwoFactor', 'sendPasswordReset', 'createTemporaryPassword', 'toggleRequirePasswordChange'] as $action) {
            Livewire::actingAs($admin)->test(Users::class)->call($action, $super->id)->assertForbidden();
        }

        $this->assertFalse($super->fresh()->must_change_password);
    }

    public function test_the_user_list_exports_as_csv_with_formulas_defused(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Person']);
        User::factory()->create(['name' => '=HYPERLINK("http://evil")', 'department' => 'Quality']);
        User::factory()->create(['name' => 'Other', 'department' => 'Finance']);

        $response = Livewire::actingAs($admin)->test(Users::class)->set('search', 'Quality')->call('exportCsv');
        $download = $response->effects['download'];
        $csv = base64_decode($download['content']);

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Other', $csv);
        $this->assertStringContainsString('name,email,role,department', $csv);
    }

    public function test_users_can_be_imported_from_csv(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        User::factory()->create(['email' => 'taken@example.com']);

        $csv = "Name,Email,Role,Department,Job title\n"
            ."Nur Aisyah,aisyah@example.com,Approver,Quality,QA Executive\n"
            ."Taken,TAKEN@example.com,user,,\n"
            ."Boss,boss@example.com,superadmin,,\n"
            ."No Email,,user,,\n"
            ."Plain,plain@example.com,,,\n";

        $component = Livewire::actingAs($admin)
            ->test(Users::class)
            ->call('openImport')
            ->set('importFile', UploadedFile::fake()->createWithContent('people.csv', $csv))
            ->set('importSendResetLinks', false)
            ->call('import')
            ->assertHasNoErrors();

        $result = $component->get('importResult');
        $this->assertSame(2, $result['created']);
        $this->assertCount(3, $result['skipped']);
        $this->assertCount(2, $result['passwords']);

        $aisyah = User::where('email', 'aisyah@example.com')->sole();
        $this->assertSame(['approver', 'Quality', 'QA Executive'], [$aisyah->role, $aisyah->department, $aisyah->job_title]);
        $this->assertTrue($aisyah->must_change_password);
        $this->assertTrue(Hash::check($result['passwords'][0]['password'], $aisyah->password));
        $this->assertSame('user', User::where('email', 'plain@example.com')->value('role'));
        $this->assertDatabaseMissing('users', ['email' => 'boss@example.com']);
        Notification::assertNothingSent();
    }

    public function test_imported_users_can_be_emailed_a_link_instead(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->call('openImport')
            ->set('importFile', UploadedFile::fake()->createWithContent('people.csv', "name,email\nNur,nur@example.com\n"))
            ->call('import')
            ->assertSet('importResult.passwords', []);

        Notification::assertSentTo(User::where('email', 'nur@example.com')->sole(), ResetPassword::class);
    }

    public function test_an_import_file_without_the_needed_columns_is_refused(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(Users::class)
            ->call('openImport')
            ->set('importFile', UploadedFile::fake()->createWithContent('people.csv', "full name,mail\nNur,nur@example.com\n"))
            ->call('import')
            ->assertHasErrors('importFile');

        $this->assertDatabaseMissing('users', ['email' => 'nur@example.com']);
    }
}
