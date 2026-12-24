<?php

namespace App\Services\Bible;

use App\Jobs\RenderVideoJob;
use App\Models\BibleDailyVerse;
use App\Models\BibleLog;
use App\Models\BibleQuestion;
use App\Models\Video;
use App\Models\YoutubeConnection;
use App\Services\Shorts\PublishingSlots;
use App\Services\Shorts\PuzzleTopics;
use App\Services\Shorts\ShortsSettings;
use App\Support\Tenant;
use Carbon\CarbonImmutable;

/**
 * The scheduled Bible work: choose verses ahead, then make, check and queue each user's videos.
 */
class BibleAutomation
{
    public function __construct(
        private DailyVerseSelector $verses,
        private QuizEngine $engine,
        private QuestionValidator $validator,
        private BibleVideoFactory $videos,
        private PublishingSlots $slots,
    ) {}

    public function chooseUpcomingVerses(): void
    {
        $today = CarbonImmutable::now((string) config('app.timezone'));

        for ($i = 0; $i <= (int) config('bible.verses_ahead_days'); $i++) {
            if ($this->verses->forDate($today->addDays($i)) === null) {
                return;
            }
        }
    }

    /**
     * Run for the current tenant. Like the other automation, only users with a working channel take part.
     *
     * @return int Videos queued for rendering.
     */
    public function runForCurrentUser(): int
    {
        $connection = YoutubeConnection::current();

        if (ShortsSettings::isPaused() || $connection === null || $connection->needs_reauth) {
            return 0;
        }

        $queued = $this->queueVerseVideos();
        $this->scheduleVerseVideos();

        return $queued + $this->queueQuizVideos((int) ShortsSettings::get('bible_quizzes_per_day') - $this->quizzesMadeToday(), automatic: true);
    }

    /**
     * Make up to $count quiz videos from unused approved questions, generating new ones when the bank runs short.
     */
    public function queueQuizVideos(int $count, bool $automatic = false): int
    {
        $waiting = Video::query()->whereIn('render_status', [Video::RENDER_PENDING, Video::RENDER_RENDERING])->count();
        $count = min($count, (int) config('shorts.max_pending_renders_per_user') - $waiting);

        if ($count <= 0) {
            return 0;
        }

        $userId = Tenant::requireId();
        $categories = (array) ShortsSettings::get('bible_categories') ?: array_keys(config('bible.categories'));
        $seed = "videos|{$userId}|{$this->today()}|".Video::query()->where('topic', PuzzleTopics::BIBLE_QUIZ)->count();
        $queued = 0;

        foreach (DeterministicOrder::sort($categories, $seed) as $position => $category) {
            // Share the videos evenly between the chosen categories.
            $share = (int) ceil(($count - $queued) / (count($categories) - $position));

            foreach ($this->unusedQuestions($category, $share, $seed) as $question) {
                $errors = $this->validator->errors($question);

                if ($errors !== []) {
                    $question->update(['status' => BibleQuestion::DISABLED]);
                    BibleLog::record('rejected', "Question {$question->id}: ".implode(' ', $errors), $userId);

                    continue;
                }

                $video = $this->videos->fromQuestion($question);
                RenderVideoJob::dispatch($video->id);
                BibleLog::record('queued', $video->title, $userId, $video->id);
                $queued++;
            }
        }

        if ($queued < $count) {
            $this->logOncePerDay('shortfall', "Only {$queued} of {$count} Bible quiz videos could be made. Import more text, approve more records or add categories.", $userId);
        }

        if ($automatic && $queued > 0) {
            ShortsSettings::set('bible_quiz_log', ['date' => $this->today(), 'count' => $this->quizzesMadeToday() + $queued]);
        }

        return $queued;
    }

    /**
     * @return list<BibleQuestion>
     */
    private function unusedQuestions(string $category, int $count, string $seed): array
    {
        if ($count <= 0) {
            return [];
        }

        $used = Video::query()->whereNotNull('puzzle_hash')->where('topic', PuzzleTopics::BIBLE_QUIZ)->pluck('puzzle_hash')->flip();
        $unused = fn () => BibleQuestion::query()->usable()->where('category', $category)->get()
            ->reject(fn (BibleQuestion $question): bool => isset($used[$question->hash]));

        $questions = $unused();

        if ($questions->count() < $count) {
            $this->engine->generate($count - $questions->count(), $seed.$category, $category);
            $questions = $unused();
        }

        return array_slice(DeterministicOrder::sort($questions, $seed, fn (BibleQuestion $question): string => $question->hash), 0, $count);
    }

    /**
     * Today's and tomorrow's verse videos, so tomorrow's is rendered well before it is due.
     */
    private function queueVerseVideos(): int
    {
        if (! ShortsSettings::get('bible_verse_videos')) {
            return 0;
        }

        $today = CarbonImmutable::parse($this->today());
        // Remembered so that a verse video the user deleted is not made again.
        $made = (array) ShortsSettings::get('bible_verse_log');
        $queued = 0;

        foreach ([$today, $today->addDay()] as $date) {
            $daily = $this->verses->forDate($date);

            if ($daily === null || in_array($date->toDateString(), $made, true)) {
                continue;
            }

            $video = Video::query()->where('puzzle_hash', BibleVideoFactory::verseHash($daily))->exists()
                ? null
                : $this->videos->fromDailyVerse($daily);

            if ($video !== null) {
                RenderVideoJob::dispatch($video->id);
                BibleLog::record('queued', $video->title, Tenant::id(), $video->id);
                $made[] = $date->toDateString();
                $queued++;
            }
        }

        ShortsSettings::set('bible_verse_log', array_slice($made, -10));

        return $queued;
    }

    /**
     * Verse videos go out on their own date at the chosen time, not in the next free slot.
     */
    private function scheduleVerseVideos(): void
    {
        if (! ShortsSettings::get('auto_schedule')) {
            return;
        }

        $timezone = (string) ShortsSettings::get('timezone');
        $time = $this->slots->normalizeTimes([(string) ShortsSettings::get('bible_verse_time')])[0] ?? '07:00';

        $videos = Video::query()->ready()
            ->where('topic', PuzzleTopics::BIBLE_VERSE)
            ->where('publish_status', Video::PUBLISH_PENDING)
            ->get();

        foreach ($videos as $video) {
            $daily = BibleDailyVerse::query()->find($video->bible_daily_verse_id);

            // A verse whose day has passed is left unscheduled.
            if ($daily === null || $daily->date->toDateString() < $this->today()) {
                continue;
            }

            $at = CarbonImmutable::parse($daily->date->toDateString().' '.$time, $timezone)->utc();
            $at = $at->max(now()->addMinutes(2)->startOfMinute());

            for ($attempt = 0; $attempt < 5; $attempt++) {
                try {
                    $this->slots->schedule($video, $at->addMinutes($attempt));

                    break;
                } catch (\RuntimeException $e) {
                    if ($attempt === 4) {
                        $this->logOncePerDay('failed', "Could not schedule \"{$video->title}\": {$e->getMessage()}", $video->user_id);
                    }
                }
            }
        }
    }

    private function quizzesMadeToday(): int
    {
        $log = (array) ShortsSettings::get('bible_quiz_log');

        return ($log['date'] ?? null) === $this->today() ? (int) ($log['count'] ?? 0) : 0;
    }

    private function today(): string
    {
        return CarbonImmutable::now((string) ShortsSettings::get('timezone'))->toDateString();
    }

    private function logOncePerDay(string $event, string $message, int $userId): void
    {
        if (! BibleLog::query()->where(['event' => $event, 'user_id' => $userId, 'message' => $message])->where('created_at', '>', now()->subDay())->exists()) {
            BibleLog::record($event, $message, $userId);
        }
    }
}
