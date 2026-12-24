<?php

use App\Jobs\RenderVideoJob;
use App\Models\BibleCharacter;
use App\Models\BibleDailyVerse;
use App\Models\BibleLog;
use App\Models\BibleQuestion;
use App\Models\BibleQuizAttempt;
use App\Models\BibleQuote;
use App\Models\User;
use App\Models\Video;
use App\Models\YoutubeConnection;
use App\Services\Bible\BibleImporter;
use App\Services\Bible\CuratedContent;
use App\Services\Bible\DailyVerseSelector;
use App\Services\Bible\QuestionValidator;
use App\Services\Bible\QuizEngine;
use App\Services\Bible\Scripture;
use App\Services\Shorts\ShortsSettings;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Database\Seeders\BibleCuratedSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    // The Bible module must never call an outside service.
    Http::preventStrayRequests();
});

/**
 * A small stand-in translation: a few real King James verses among distinct filler text.
 */
function importSampleBible(): void
{
    $rows = [
        ['Genesis', 4, 9, 'And the LORD said unto Cain, Where is Abel thy brother? And he said, I know not: Am I my brother\'s keeper?'],
        ['John', 3, 16, 'For God so loved the world, that he gave his only begotten Son, that whosoever believeth in him should not perish, but have everlasting life.'],
        // The same words in two places: neither may be used to ask where they are from.
        ['Psalms', 14, 1, 'The fool hath said in his heart, There is no God. They are corrupt, abominable works.'],
        ['Psalms', 53, 1, 'The fool hath said in his heart, There is no God. They are corrupt, abominable works.'],
    ];

    $colours = ['crimson', 'golden', 'silver', 'purple', 'scarlet', 'emerald', 'ivory', 'copper', 'violet', 'amber', 'indigo', 'russet'];
    $things = ['mountain', 'river', 'garden', 'harvest', 'shepherd', 'vineyard', 'temple', 'desert', 'fountain', 'meadow'];

    foreach (range(1, 4) as $chapter) {
        foreach (range(1, 10) as $verse) {
            $first = $colours[($chapter * 10 + $verse) % 12];
            $rows[] = ['Ruth', $chapter, $verse, "Chapter {$chapter} item {$verse}: the {$first} {$things[$verse - 1]} stood beside the {$things[($verse + 3) % 10]} until evening {$chapter}{$verse}."];
        }
    }

    $path = tempnam(sys_get_temp_dir(), 'bible').'.csv';
    $handle = fopen($path, 'w');
    fputcsv($handle, ['book', 'chapter', 'verse', 'text'], escape: '');

    foreach ($rows as $row) {
        fputcsv($handle, $row, escape: '');
    }

    fclose($handle);
    app(BibleImporter::class)->import($path, 'KJV', 'Sample', allowPartial: true);
    unlink($path);
}

function connectedUser(): User
{
    $user = User::factory()->create();

    Tenant::run($user->id, fn () => YoutubeConnection::query()->create([
        'channel_id' => 'channel', 'channel_title' => 'Channel', 'access_token' => 'token',
    ]));

    return $user;
}

test('the canon has 66 books and 1189 chapters', function () {
    $books = collect(config('bible.books'));

    expect($books)->toHaveCount(66)
        ->and($books->sum(2))->toBe(1189)
        ->and($books->where(1, 'old'))->toHaveCount(39);
});

test('the bundled King James Version imports without naming a path', function () {
    $this->artisan('bible:import')->assertSuccessful();

    expect(app(Scripture::class)->verses()->count())->toBe(31102)
        ->and(app(Scripture::class)->find('John 11:35')->text)->toBe('Jesus wept.');
});

test('an incomplete file is refused and translator notes are removed', function () {
    $path = tempnam(sys_get_temp_dir(), 'bible').'.json';
    file_put_contents($path, json_encode([['book' => 'Genesis', 'chapter' => 1, 'verse' => 4, 'text' => '¶ And God saw the light, that {it was} good.{the light from: Heb. between}']]));

    expect(fn () => app(BibleImporter::class)->import($path, 'KJV', 'Sample'))->toThrow(RuntimeException::class, 'Incomplete Bible');

    app(BibleImporter::class)->import($path, 'KJV', 'Sample', allowPartial: true);
    unlink($path);

    expect(app(Scripture::class)->find('Genesis 1:4')->text)->toBe('And God saw the light, that it was good.');
});

test('verse-per-line files are read and italic marks are removed', function () {
    $path = tempnam(sys_get_temp_dir(), 'bible').'.txt';
    file_put_contents($path, "GEN 1:2 And darkness [was] upon the face of the deep.\r\nJOH 11:35 ¶ Jesus wept.\r\nGEN 4:9 Am I my brother’s keeper?\r\n");

    app(BibleImporter::class)->import($path, 'KJV', 'Sample', allowPartial: true);
    unlink($path);

    expect(app(Scripture::class)->find('Genesis 1:2')->text)->toBe('And darkness was upon the face of the deep.')
        ->and(app(Scripture::class)->find('John 11:35')->text)->toBe('Jesus wept.')
        ->and(app(Scripture::class)->find('Genesis 4:9')->text)->toBe('Am I my brother\'s keeper?');
});

test('a file with margin notes run into the verses is refused', function () {
    $path = tempnam(sys_get_temp_dir(), 'bible').'.json';
    file_put_contents($path, json_encode([['book' => 'Exodus', 'chapter' => 17, 'verse' => 16, 'text' => 'from generation to generation. : Heb. the hand upon the throne']]));

    expect(fn () => app(BibleImporter::class)->import($path, 'KJV', 'Sample', allowPartial: true))->toThrow(RuntimeException::class, 'notes mixed into the text');

    unlink($path);
});

test('generated questions are valid, never repeated and the same for the same seed', function () {
    importSampleBible();

    $first = collect(app(QuizEngine::class)->generate(60, 'seed'));

    expect($first->pluck('category')->unique())->toContain('books', 'numbers', 'identification', 'completion')
        ->and($first->pluck('hash')->unique())->toHaveCount($first->count());

    foreach ($first as $question) {
        expect(app(QuestionValidator::class)->errors($question))->toBe([])
            ->and($question->options)->toContain($question->answer);
    }

    $second = collect(app(QuizEngine::class)->generate(60, 'seed'));
    expect($second->pluck('hash')->intersect($first->pluck('hash')))->toBeEmpty();

    BibleQuestion::query()->delete();
    expect(collect(app(QuizEngine::class)->generate(60, 'seed'))->pluck('hash')->all())->toBe($first->pluck('hash')->all());
});

test('verses found in more than one place are not used to ask where they are from', function () {
    importSampleBible();

    $questions = collect(app(QuizEngine::class)->generate(500, 'seed', 'identification'));

    expect($questions)->not->toBeEmpty()
        ->and($questions->pluck('reference'))->not->toContain('Psalms 14:1', 'Psalms 53:1');
});

test('curated records are only used once approved, and a misquotation cannot be approved', function () {
    importSampleBible();
    $this->seed(BibleCuratedSeeder::class);

    expect(app(QuizEngine::class)->generate(10, 'seed', 'characters'))->toBe([])
        ->and(app(QuizEngine::class)->generate(10, 'seed', 'quotes'))->toBe([]);

    $wrong = BibleQuote::query()->create(['speaker' => 'Cain', 'reference' => 'Genesis 4:9', 'excerpt' => 'Am I the keeper of my brother?']);
    expect(app(CuratedContent::class)->approve($wrong))->not->toBe([])
        ->and($wrong->fresh()->status)->toBe('pending');

    $quote = BibleQuote::query()->where('excerpt', 'Am I my brother\'s keeper?')->firstOrFail();
    expect(app(CuratedContent::class)->approve($quote))->toBe([]);

    foreach (['Noah', 'Moses', 'David'] as $name) {
        BibleCharacter::query()->where('name', $name)->update(['status' => 'approved']);
    }

    [$question] = app(QuizEngine::class)->generate(1, 'seed', 'quotes');
    expect($question->answer)->toBe('Cain')->and($question->passage)->toBe('Am I my brother\'s keeper?');

    // Changing the record withdraws the question built from it.
    app(CuratedContent::class)->withdraw($quote);
    expect(BibleQuestion::query()->where('category', 'quotes')->exists())->toBeFalse();
});

test('the daily verse is chosen once per date and does not repeat within the window', function () {
    importSampleBible();
    ShortsSettings::set('bible_verse_rules', ['source' => 'bible', 'no_repeat_days' => 30]);

    $selector = app(DailyVerseSelector::class);
    $start = CarbonImmutable::parse('2027-01-01');
    $references = collect(range(0, 19))->map(fn (int $day): string => $selector->forDate($start->addDays($day))->reference);

    expect($references->unique())->toHaveCount(20)
        ->and($selector->forDate($start)->reference)->toBe($references->first())
        ->and(BibleDailyVerse::query()->count())->toBe(20);
});

test('automation queues quiz and verse videos once, at the configured time, without outside calls', function () {
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2027-03-01 02:00', 'UTC'));
    importSampleBible();
    ShortsSettings::set('bible_verse_rules', ['source' => 'bible']);
    $user = connectedUser();

    Tenant::run($user->id, function (): void {
        ShortsSettings::set('bible_quizzes_per_day', 3);
        ShortsSettings::set('bible_verse_videos', true);
        ShortsSettings::set('bible_verse_time', '08:30');
        ShortsSettings::set('timezone', 'UTC');
    });

    $this->artisan('bible:automate')->assertSuccessful();
    $this->artisan('bible:automate')->assertSuccessful();

    $videos = Video::query()->withoutGlobalScopes()->get();

    expect($videos->where('topic', 'bible_quiz'))->toHaveCount(3)
        ->and($videos->where('topic', 'bible_verse'))->toHaveCount(2)
        ->and($videos->every(fn (Video $video): bool => $video->user_id === $user->id))->toBeTrue()
        ->and(BibleLog::query()->where('event', 'queued')->count())->toBe(5);

    Queue::assertPushed(RenderVideoJob::class, 5);

    // Once rendered, the verse is scheduled for its own date and time rather than the next free slot.
    Video::query()->withoutGlobalScopes()->update(['render_status' => 'ready', 'file_path' => 'video.mp4']);
    $this->artisan('shorts:auto-schedule')->assertSuccessful();
    $this->artisan('bible:automate')->assertSuccessful();

    $verseTimes = Video::query()->withoutGlobalScopes()->where('topic', 'bible_verse')->orderBy('id')->get()
        ->map(fn (Video $video): string => $video->scheduled_at->format('Y-m-d H:i'))->all();

    expect($verseTimes)->toBe(['2027-03-01 08:30', '2027-03-02 08:30']);

    Video::query()->withoutGlobalScopes()->where('topic', 'bible_verse')->first()->update(['publish_status' => 'failed', 'publish_error' => 'boom']);
    expect(BibleLog::query()->where('event', 'failed')->value('message'))->toContain('boom');
});

test('members take a quiz and are scored from the stored answers', function () {
    importSampleBible();
    $this->actingAs(User::factory()->create());

    $page = Livewire::test('pages::bible-quiz')->set('count', 4)->call('start')->assertHasNoErrors()
        ->call('submit')->assertHasErrors('answers');

    $attempt = BibleQuizAttempt::query()->firstOrFail();
    $answers = array_column($attempt->questions, 'answer');
    $answers[0] = collect($attempt->questions[0]['options'])->first(fn (string $option): bool => $option !== $answers[0]);

    $page->set('answers', $answers)->call('submit')->assertSee('You scored 3 out of 4');

    expect($attempt->fresh()->score)->toBe(3);
});

test('only administrators manage Bible content', function () {
    importSampleBible();
    $member = User::factory()->create();
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();

    $this->actingAs($member)->get(route('bible.admin'))->assertForbidden();
    $this->actingAs($member)->get(route('bible.index'))->assertOk()->assertSee('No AI is used');
    $this->actingAs($member)->get(route('bible.quiz'))->assertOk();
    Livewire::actingAs($member)->test('pages::bible-admin')->assertForbidden();

    $page = Livewire::actingAs($admin)->test('pages::bible-admin')
        ->call('edit')
        ->set('form.name', 'Ruth')
        ->set('form.identity', 'The Moabite woman who stayed with Naomi')
        ->set('form.references', 'Ruth 1:1')
        ->set('form.events', 'Gleaned in the fields of Boaz | Ruth 2:3')
        ->call('save')->assertHasNoErrors();

    $character = BibleCharacter::query()->firstOrFail();
    expect($character->status)->toBe('pending');

    $page->call('approve', $character->id);
    expect($character->fresh()->status)->toBe('approved');

    foreach (['quotes', 'facts', 'collections', 'questions', 'verses', 'settings'] as $tab) {
        $page->set('tab', $tab)->assertOk();
    }
});
