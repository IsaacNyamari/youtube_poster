<?php

use App\Models\User;
use App\Models\Video;
use App\Services\Shorts\PublishingSlots;
use App\Services\Shorts\ShortsSettings;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    // A Monday.
    $this->travelTo('2027-03-01 08:00:00');
    $this->user = User::factory()->create();
    Tenant::run($this->user->id, fn () => ShortsSettings::set('timezone', 'UTC'));
});

test('upcoming videos move onto the chosen pattern in their current order', function () {
    $later = Video::factory()->for($this->user)->scheduledAt('2027-03-03 10:00:00')->create();
    $sooner = Video::factory()->for($this->user)->scheduledAt('2027-03-02 10:00:00')->create();
    $third = Video::factory()->for($this->user)->scheduledAt('2027-03-04 10:00:00')->create();

    $this->actingAs($this->user);

    Livewire::test('pages::publishing')
        ->set('rescheduleFrom', '2027-03-05')
        ->set('rescheduleTimes', '18:00, 07:30')
        ->set('rescheduleWeekdays', ['6'])
        ->call('reschedule')
        ->assertHasNoErrors();

    expect($sooner->fresh()->scheduled_at->toDateTimeString())->toBe('2027-03-06 07:30:00')
        ->and($later->fresh()->scheduled_at->toDateTimeString())->toBe('2027-03-06 18:00:00')
        ->and($third->fresh()->scheduled_at->toDateTimeString())->toBe('2027-03-13 07:30:00');
});

test('nothing moves when the pattern cannot hold every video', function () {
    $videos = Video::factory()->count(3)->for($this->user)->sequence(
        ['publish_status' => Video::PUBLISH_SCHEDULED, 'scheduled_at' => '2027-03-02 10:00:00'],
        ['publish_status' => Video::PUBLISH_SCHEDULED, 'scheduled_at' => '2027-03-03 10:00:00'],
        ['publish_status' => Video::PUBLISH_SCHEDULED, 'scheduled_at' => '2027-03-04 10:00:00'],
    )->create();

    // Only one slot lies within the two year limit.
    expect(fn () => Tenant::run($this->user->id, fn () => app(PublishingSlots::class)->reschedule('2029-02-28', ['10:00'], 90, [1, 2, 3, 4, 5, 6, 7])))
        ->toThrow(RuntimeException::class);

    expect($videos->first()->fresh()->scheduled_at->toDateTimeString())->toBe('2027-03-02 10:00:00');
});
