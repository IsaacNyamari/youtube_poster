<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_signed_in_users_choose_a_module_and_see_only_its_navigation(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('login'))->assertRedirect(route('modules'));
        $this->get(route('modules'))->assertOk()->assertSee(route('maths.index'))->assertSee(route('bible.index'));

        $this->get(route('maths.index'))->assertSee('Maths puzzles')->assertDontSee('Daily verse');
        $this->get(route('videos.index'))->assertSee('Maths puzzles')->assertDontSee('Daily verse');
        $this->get(route('bible.index'))->assertSee('Daily verse')->assertDontSee('Maths puzzles');
    }
}
