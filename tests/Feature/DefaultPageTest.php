<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DefaultPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_drive_is_the_default_page_once_logged_in(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/')->assertRedirect(route('drive.index'));
        $this->get('/dashboard')->assertRedirect(route('drive.index'));
        $this->get('/drive')->assertOk()->assertDontSee('Dashboard');
    }
}
