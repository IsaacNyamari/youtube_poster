<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Video;
use App\Services\Shorts\PuzzleTopics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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

        $this->get(route('dashboard'))->assertRedirect(route('modules'));
        $this->withSession(['module' => 'maths'])->get(route('dashboard'))->assertOk();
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

    public function test_shared_pages_show_only_the_selected_modules_videos(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        Video::factory()->create(['user_id' => $user->id, 'title' => 'A maths puzzle']);
        Video::factory()->create(['user_id' => $user->id, 'title' => 'A Bible quiz', 'topic' => PuzzleTopics::BIBLE_QUIZ]);

        foreach (['dashboard', 'videos.index'] as $page) {
            $this->withSession(['module' => 'maths'])->get(route($page))->assertSee('A maths puzzle')->assertDontSee('A Bible quiz');
            $this->withSession(['module' => 'bible'])->get(route($page))->assertSee('A Bible quiz')->assertDontSee('A maths puzzle');
        }

        session(['module' => 'bible']);
        Livewire::test('pages::videos')->call('deleteAll');

        $this->assertSame(['A maths puzzle'], Video::pluck('title')->all());
    }
}
