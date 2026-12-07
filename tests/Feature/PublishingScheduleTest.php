<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Video;
use App\Services\Shorts\PublishingSlots;
use App\Services\Shorts\ShortsSettings;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PublishingScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_auto_fill_schedules_videos_more_than_six_months_ahead(): void
    {
        $user = User::factory()->create();
        Video::factory()->count(200)->for($user)->create();

        $scheduled = Tenant::run($user->id, function (): int {
            ShortsSettings::set('post_times', ['10:00']);
            ShortsSettings::set('timezone', 'UTC');
            ShortsSettings::set('days_ahead', 365);

            return app(PublishingSlots::class)->autoFill();
        });

        $this->assertSame(200, $scheduled);
        $this->assertTrue(Video::withoutGlobalScopes()->latest('scheduled_at')->first()->scheduled_at->gt(now()->addMonths(6)));
    }

    public function test_days_ahead_can_be_set_up_to_two_years(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::publishing')
            ->set('daysAhead', PublishingSlots::MAX_DAYS_AHEAD)
            ->call('save')
            ->assertHasNoErrors()
            ->set('daysAhead', PublishingSlots::MAX_DAYS_AHEAD + 1)
            ->call('save')
            ->assertHasErrors(['daysAhead' => 'max']);
    }
}
