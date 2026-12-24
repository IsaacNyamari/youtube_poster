<?php

namespace App\Services\Bible;

use App\Models\BibleCollection;
use App\Models\BibleDailyVerse;
use App\Models\BibleLog;
use App\Services\Shorts\ShortsSettings;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Picks one verse per date from the approved collections or the whole text, without repeating too soon.
 */
class DailyVerseSelector
{
    public function __construct(private Scripture $scripture) {}

    /**
     * @return array{source: string, topic: string, testament: string, no_repeat_days: int}
     */
    public static function rules(): array
    {
        $stored = ShortsSettings::get('bible_verse_rules') ?? [];

        return [
            'source' => (string) ($stored['source'] ?? 'collections'),
            'topic' => (string) ($stored['topic'] ?? ''),
            'testament' => (string) ($stored['testament'] ?? ''),
            'no_repeat_days' => (int) ($stored['no_repeat_days'] ?? 365),
        ];
    }

    /**
     * The verse of a date, choosing and recording one when the date has none yet.
     */
    public function forDate(CarbonInterface $date): ?BibleDailyVerse
    {
        $day = CarbonImmutable::parse($date->toDateString());
        $existing = BibleDailyVerse::query()->whereDate('date', $day->toDateString())->first();

        if ($existing !== null) {
            return $existing;
        }

        $reference = $this->pick($day);

        if ($reference === null) {
            if (! BibleLog::query()->where('event', 'no_verse')->where('created_at', '>', now()->subDay())->exists()) {
                BibleLog::record('no_verse', 'No eligible daily verse. Import a translation and check the verse rules and approved collections.');
            }

            return null;
        }

        return BibleDailyVerse::create(['date' => $day->toDateString(), 'reference' => $reference]);
    }

    private function pick(CarbonImmutable $day): ?string
    {
        $candidates = $this->candidates();

        if ($candidates === []) {
            return null;
        }

        $window = max(0, (int) self::rules()['no_repeat_days']);
        $recent = BibleDailyVerse::query()
            ->whereDate('date', '>=', $day->subDays($window)->toDateString())
            ->whereDate('date', '<=', $day->addDays($window)->toDateString())
            ->pluck('reference')
            ->flip();

        $seed = 'daily|'.$day->toDateString();

        foreach (DeterministicOrder::sort($candidates, $seed) as $reference) {
            if (! isset($recent[$reference]) && $this->suits($reference)) {
                return $reference;
            }
        }

        // Every candidate was used within the window: take the one used longest ago.
        $lastUsed = BibleDailyVerse::query()->selectRaw('reference, max(date) as last')->groupBy('reference')->pluck('last', 'reference');

        return collect($candidates)->filter(fn (string $reference): bool => $this->suits($reference))
            ->sortBy(fn (string $reference): string => (string) ($lastUsed[$reference] ?? ''))
            ->first();
    }

    private function suits(string $reference): bool
    {
        $verse = $this->scripture->find($reference);
        ['min' => $min, 'max' => $max] = config('bible.daily_verse_length');

        return $verse !== null && mb_strlen($verse->text) >= $min && mb_strlen($verse->text) <= $max;
    }

    /**
     * @return list<string>
     */
    private function candidates(): array
    {
        $rules = self::rules();
        $books = config('bible.books');
        $inTestament = fn (int $book): bool => $rules['testament'] === '' || $books[$book - 1][1] === $rules['testament'];

        if ($rules['source'] === 'collections') {
            return array_values(BibleCollection::query()->approved()
                ->when($rules['topic'] !== '', fn ($query) => $query->where('topic', $rules['topic']))
                ->get()
                ->flatMap(fn (BibleCollection $collection) => $collection->references)
                ->unique()
                ->filter(fn (string $reference): bool => ($parts = BibleReference::parse($reference)) !== null && $inTestament($parts['book']))
                ->all());
        }

        return array_values($this->scripture->verses()->toBase()->get(['book', 'chapter', 'verse'])
            ->filter(fn (object $row): bool => $inTestament((int) $row->book))
            ->map(fn (object $row): string => BibleReference::format((int) $row->book, (int) $row->chapter, (int) $row->verse))
            ->all());
    }
}
