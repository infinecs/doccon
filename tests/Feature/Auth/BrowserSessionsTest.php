<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Volt;
use Tests\TestCase;

class BrowserSessionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'database']);
    }

    protected function seedSession(User $user, string $id, string $ipAddress, string $userAgent, int $lastActivity): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'payload' => base64_encode(serialize([])),
            'last_activity' => $lastActivity,
        ]);
    }

    public function test_a_user_sees_their_active_sessions(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->seedSession($user, session()->getId(), '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0 Safari/537.36', now()->timestamp);
        $this->seedSession($user, 'other-session-id', '10.0.0.5', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) Safari/604.1', now()->subHours(2)->timestamp);

        $component = Volt::test('profile.browser-sessions-form');

        $this->assertCount(2, $component->get('sessions'));
    }

    public function test_a_user_can_log_out_other_sessions_with_correct_password(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $currentId = session()->getId();
        $this->seedSession($user, $currentId, '127.0.0.1', 'Mozilla/5.0 Chrome/120.0', now()->timestamp);
        $this->seedSession($user, 'other-session-id', '10.0.0.5', 'Mozilla/5.0 Firefox/120.0', now()->timestamp);

        Volt::test('profile.browser-sessions-form')
            ->set('password', 'password')
            ->call('confirmLogoutOtherSessions')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sessions', ['id' => $currentId]);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-session-id']);
    }

    public function test_logging_out_other_sessions_requires_the_correct_password(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->seedSession($user, session()->getId(), '127.0.0.1', 'Mozilla/5.0 Chrome/120.0', now()->timestamp);
        $this->seedSession($user, 'other-session-id', '10.0.0.5', 'Mozilla/5.0 Firefox/120.0', now()->timestamp);

        Volt::test('profile.browser-sessions-form')
            ->set('password', 'wrong-password')
            ->call('confirmLogoutOtherSessions')
            ->assertHasErrors('password');

        $this->assertDatabaseHas('sessions', ['id' => 'other-session-id']);
    }

    public function test_a_user_only_sees_their_own_sessions(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->actingAs($user);

        $this->seedSession($user, session()->getId(), '127.0.0.1', 'Mozilla/5.0 Chrome/120.0', now()->timestamp);
        $this->seedSession($otherUser, 'someone-elses-session', '10.0.0.9', 'Mozilla/5.0 Firefox/120.0', now()->timestamp);

        $component = Volt::test('profile.browser-sessions-form');

        $this->assertCount(1, $component->get('sessions'));
    }
}
