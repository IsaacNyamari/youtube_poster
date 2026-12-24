<?php

use App\Jobs\GenerateVideosJob;
use App\Jobs\RenderVideoJob;
use App\Models\User;
use App\Models\Video;
use App\Services\Shorts\MathQuestionGenerator;
use App\Services\Shorts\PuzzleTopics;
use App\Services\Shorts\VideoGenerator;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('every maths topic produces short questions with an answer', function (string $topic) {
    $generator = new MathQuestionGenerator;

    for ($i = 0; $i < 100; $i++) {
        $question = $generator->make($topic);

        expect($question['answer'])->not->toBe('')
            ->and(strlen($question['answer']))->toBeLessThanOrEqual(64)
            ->and(count($question['lines']))->toBeLessThanOrEqual(6)
            ->and(max(array_map('mb_strlen', $question['lines'])))->toBeLessThanOrEqual(32);
    }
})->with(array_keys(PuzzleTopics::MATH));

test('at least one topic must be ticked before videos are generated', function (string $page) {
    Queue::fake();
    $this->actingAs(User::factory()->create());

    Livewire::test($page)
        ->call('generate')
        ->assertHasErrors(['topics' => 'required']);

    Queue::assertNothingPushed();

    Livewire::test($page)
        ->set('topics', ['vectors', 'topology'])
        ->call('generate')
        ->assertHasNoErrors();

    Queue::assertPushed(GenerateVideosJob::class, fn (GenerateVideosJob $job): bool => collect($job->topics)->sort()->values()->all() === ['topology', 'vectors']);
})->with(['pages::maths', 'pages::videos']);

test('maths videos store their question and keep their topic when regenerated', function () {
    Queue::fake([RenderVideoJob::class]);
    $user = User::factory()->create();

    (new GenerateVideosJob(2, $user->id, ['graph_theory']))->handle(app(VideoGenerator::class));

    $video = Tenant::run($user->id, fn (): Video => app(VideoGenerator::class)->reroll(Video::query()->firstOrFail()));

    expect($video->topic)->toBe('graph_theory')
        ->and($video->question)->not->toBeEmpty()
        ->and($video->answerText())->toBe($video->answer)
        ->and($video->base_number)->toBeNull();

    $this->actingAs($user)->withSession(['module' => 'maths'])->get(route('videos.index'))->assertOk()->assertSee('Graph Theory');
});
