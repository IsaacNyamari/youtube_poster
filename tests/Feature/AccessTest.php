<?php

use App\Jobs\GenerateVideosJob;
use App\Models\User;
use App\Models\YoutubeConnection;
use App\Services\Shorts\ShortsSettings;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function administrator(): User
{
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true, 'modules' => null])->save();

    return $admin;
}

test('an unapproved account is held on the waiting page', function () {
    $this->actingAs(User::factory()->pending()->create());

    foreach (['modules', 'dashboard', 'maths.index', 'videos.index', 'audio.index', 'youtube.edit', 'profile.edit'] as $route) {
        $this->get(route($route))->assertRedirect(route('approval.pending'));
    }

    $this->get(route('approval.pending'))->assertOk()->assertSee('Waiting for approval');
});

test('a single module account only opens its own module', function () {
    $this->actingAs(User::factory()->create(['modules' => ['bible']]));

    $this->get(route('maths.index'))->assertForbidden();
    $this->get(route('modules'))->assertRedirect(route('bible.index'));
    $this->withSession(['module' => 'maths'])->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Bible dashboard')
        ->assertDontSee(route('maths.index'))
        ->assertDontSee('Switch module')
        ->assertDontSee(route('users.index'));
});

test('an administrator has both modules', function () {
    $this->actingAs(administrator());

    $this->get(route('modules'))->assertOk()->assertSee(route('maths.index'))->assertSee(route('bible.index'));
    $this->get(route('maths.index'))->assertOk();
    $this->get(route('bible.index'))->assertOk();
});

test('only an administrator can manage users', function () {
    $member = User::factory()->create();

    $this->actingAs($member)->get(route('users.index'))->assertForbidden();
    Livewire::actingAs($member)->test('pages::users')->assertForbidden();
});

test('an administrator approves accounts and changes their modules', function () {
    $member = User::factory()->pending()->create(['modules' => ['maths']]);
    $page = Livewire::actingAs(administrator())->test('pages::users')->assertSet("access.{$member->id}", 'maths');

    $page->call('approve', $member->id);
    expect($member->refresh()->isApproved())->toBeTrue()->and($member->allowedModules())->toBe(['maths']);

    $page->set("access.{$member->id}", 'both');
    expect($member->refresh()->allowedModules())->toBe(['maths', 'bible']);

    $page->call('reject', $member->id)->assertForbidden();

    $page = Livewire::test('pages::users')->call('revoke', $member->id);
    expect($member->refresh()->isApproved())->toBeFalse();

    $page->call('reject', $member->id);
    expect(User::find($member->id))->toBeNull();
});

test('automation skips unapproved accounts and modules the user does not have', function () {
    Queue::fake();

    $maths = User::factory()->create(['modules' => ['maths']]);
    $bible = User::factory()->create(['modules' => ['bible']]);
    $pending = User::factory()->pending()->create();

    foreach ([$maths, $bible, $pending] as $user) {
        Tenant::run($user->id, function () {
            ShortsSettings::set('auto_generate', true);
            YoutubeConnection::create(['channel_id' => fake()->uuid(), 'channel_title' => 'Channel', 'access_token' => 'token', 'refresh_token' => 'refresh']);
        });
    }

    $this->artisan('shorts:auto-generate')->assertSuccessful();

    Queue::assertPushed(GenerateVideosJob::class, 1);
    Queue::assertPushed(GenerateVideosJob::class, fn (GenerateVideosJob $job) => $job->userId === $maths->id);
});
