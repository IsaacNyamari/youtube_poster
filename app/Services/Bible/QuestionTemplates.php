<?php

namespace App\Services\Bible;

use App\Models\BibleCharacter;
use App\Models\BibleCollection;
use App\Models\BibleFact;
use App\Models\BibleQuote;
use App\Models\BibleVerse;

/**
 * Turns each template in config/bible.php into candidate questions built from stored Scripture,
 * the canon and approved curated records. The same seed always yields the same candidates.
 */
class QuestionTemplates
{
    public const BLANK = '_____';

    private const TESTAMENTS = ['old' => 'Old', 'new' => 'New'];

    public function __construct(private Scripture $scripture) {}

    /**
     * @return iterable<array<string, mixed>>
     */
    public function candidates(string $template, string $seed): iterable
    {
        return match ($template) {
            'book_after' => $this->neighbouringBook($template, 1, $seed),
            'book_before' => $this->neighbouringBook($template, -1, $seed),
            'book_total' => $this->bookTotals($seed),
            'book_testament' => $this->testaments($seed),
            'book_position' => $this->bookPositions($seed),
            'chapter_count' => $this->chapterCounts($seed),
            'verse_count' => $this->verseCounts($seed),
            'identify_book', 'identify_chapter', 'identify_reference', 'complete_verse' => $this->fromVerses($template, $seed),
            'character_event' => $this->characterEvents($seed),
            'character_identity' => $this->characterIdentities($seed),
            'who_said' => $this->quotes($seed),
            'fact' => $this->facts($seed),
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    private function bookNames(): array
    {
        return array_column(BibleReference::books(), 0);
    }

    /**
     * @param  array<string, string|int>  $replace
     * @param  array<array-key, string|int>  $distractors
     * @return array<string, mixed>
     */
    private function draft(string $template, string $subject, array $replace, string $answer, array $distractors, ?string $passage = null, ?string $reference = null, bool $translated = false, ?string $difficulty = null): array
    {
        $config = config("bible.templates.{$template}");
        $translationId = $translated ? $this->scripture->translation()?->id : null;
        $hash = sha1($template.'|'.$translationId.'|'.$subject);
        $prompt = $config['prompt'];

        foreach ($replace as $key => $value) {
            $prompt = str_replace(':'.$key, (string) $value, $prompt);
        }

        $options = in_array($answer, ['True', 'False'], true)
            ? ['True', 'False']
            : DeterministicOrder::sort([$answer, ...array_map('strval', array_slice($distractors, 0, 3))], $hash);

        return [
            'translation_id' => $translationId,
            'template' => $template,
            'category' => $config['category'],
            'difficulty' => $difficulty ?? $config['difficulty'],
            'prompt' => $prompt,
            'passage' => $passage,
            'options' => $options,
            'answer' => $answer,
            'reference' => $reference,
            'subject' => $subject,
            'hash' => $hash,
        ];
    }

    /**
     * Wrong numbers close to the right one.
     *
     * @return list<int>
     */
    private function nearbyNumbers(int $answer, string $seed): array
    {
        $candidates = array_filter(range($answer - 6, $answer + 6), fn (int $n): bool => $n > 0 && $n !== $answer);

        return array_slice(DeterministicOrder::sort($candidates, $seed), 0, 3);
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function neighbouringBook(string $template, int $step, string $seed): iterable
    {
        $books = $this->bookNames();

        foreach (DeterministicOrder::sort(array_keys($books), $seed.$template) as $index) {
            if (! isset($books[$index + $step])) {
                continue;
            }

            $answer = $books[$index + $step];
            $near = array_filter(array_slice($books, max(0, $index - 4), 9), fn (string $book): bool => ! in_array($book, [$answer, $books[$index]], true));

            yield $this->draft($template, 'book:'.($index + 1), ['book' => $books[$index]], $answer, DeterministicOrder::sort($near, $seed.$index));
        }
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function bookTotals(string $seed): iterable
    {
        $sections = ['the Old Testament' => 39, 'the New Testament' => 27, 'the whole Bible' => 66];

        foreach (DeterministicOrder::sort(array_keys($sections), $seed) as $section) {
            yield $this->draft('book_total', $section, ['section' => $section], (string) $sections[$section], $this->nearbyNumbers($sections[$section], $seed.$section));
        }
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function testaments(string $seed): iterable
    {
        foreach (DeterministicOrder::sort(array_keys(BibleReference::books()), $seed.'testament') as $index) {
            [$book, $testament] = BibleReference::books()[$index];
            // Which statement is made is fixed per book, so a book is never asked both ways.
            $claimed = crc32($book) % 2 === 0 ? $testament : ($testament === 'old' ? 'new' : 'old');

            yield $this->draft('book_testament', 'book:'.($index + 1), ['book' => $book, 'testament' => self::TESTAMENTS[$claimed]], $claimed === $testament ? 'True' : 'False', []);
        }
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function bookPositions(string $seed): iterable
    {
        $books = $this->bookNames();

        foreach (DeterministicOrder::sort(array_keys($books), $seed.'position') as $index) {
            $near = array_filter(array_slice($books, max(0, $index - 4), 9), fn (string $book): bool => $book !== $books[$index]);

            yield $this->draft('book_position', 'book:'.($index + 1), ['position' => $index + 1], $books[$index], DeterministicOrder::sort($near, $seed.$index));
        }
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function chapterCounts(string $seed): iterable
    {
        foreach (DeterministicOrder::sort(array_keys(BibleReference::books()), $seed.'chapters') as $index) {
            [$book, , $expected] = BibleReference::books()[$index];
            $stored = (int) $this->scripture->verses()->where('book', $index + 1)->distinct()->count('chapter');

            // Only ask about books whose stored chapters are all there.
            if ($stored === $expected) {
                yield $this->draft('chapter_count', 'book:'.($index + 1), ['book' => $book], (string) $stored, $this->nearbyNumbers($stored, $seed.$book), translated: true);
            }
        }
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function verseCounts(string $seed): iterable
    {
        $chapters = $this->scripture->verses()
            ->selectRaw('book, chapter, count(*) as total, max(verse) as last')
            ->groupBy('book', 'chapter')
            ->toBase()
            ->get()
            // A chapter with gaps in its numbering has no single obvious verse count.
            ->filter(fn (object $row): bool => (int) $row->total === (int) $row->last);

        foreach (DeterministicOrder::sort($chapters, $seed, fn (object $row): string => "{$row->book}.{$row->chapter}") as $row) {
            $subject = "{$row->book}.{$row->chapter}";

            yield $this->draft('verse_count', $subject, ['book' => BibleReference::bookName((int) $row->book), 'chapter' => $row->chapter], (string) $row->total, $this->nearbyNumbers((int) $row->total, $seed.$subject), reference: BibleReference::bookName((int) $row->book).' '.$row->chapter, translated: true);
        }
    }

    /**
     * Verses to quiz on: the approved collections first (well-known passages), then the rest of the text.
     *
     * @return iterable<BibleVerse>
     */
    private function quizVerses(string $seed): iterable
    {
        ['min' => $min, 'max' => $max] = config('bible.quiz_verse_length');
        $suits = fn (BibleVerse $verse): bool => mb_strlen($verse->text) >= $min && mb_strlen($verse->text) <= $max && $this->scripture->isDistinctive($verse);

        $references = BibleCollection::query()->approved()->get()->flatMap(fn (BibleCollection $collection) => $collection->references)->unique()->values();

        foreach (DeterministicOrder::sort($references, $seed) as $reference) {
            $verse = $this->scripture->find($reference);

            if ($verse !== null && $suits($verse)) {
                yield $verse;
            }
        }

        foreach (DeterministicOrder::sort($this->scripture->verses()->pluck('id'), $seed) as $id) {
            $verse = BibleVerse::query()->whereKey($id)->first();

            if ($verse !== null && $suits($verse)) {
                yield $verse;
            }
        }
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function fromVerses(string $template, string $seed): iterable
    {
        foreach ($this->quizVerses($seed.$template) as $verse) {
            $draft = match ($template) {
                'identify_book' => $this->identifyBook($verse, $seed),
                'identify_chapter' => $this->identifyChapter($verse, $seed),
                'identify_reference' => $this->identifyReference($verse, $seed),
                default => $this->completeVerse($verse, $seed),
            };

            if ($draft !== null) {
                yield $draft;
            }
        }
    }

    private function subjectOf(BibleVerse $verse): string
    {
        return "{$verse->book}.{$verse->chapter}.{$verse->verse}";
    }

    /**
     * Other books of the same testament make the fairest wrong answers.
     *
     * @return list<string>
     */
    private function otherBooks(int $book, string $seed): array
    {
        $testament = BibleReference::books()[$book - 1][1];
        $others = [];

        foreach (BibleReference::books() as $index => [$name, $bookTestament]) {
            if ($bookTestament === $testament && $index !== $book - 1) {
                $others[] = $name;
            }
        }

        return DeterministicOrder::sort($others, $seed);
    }

    /**
     * @return array<string, mixed>
     */
    private function identifyBook(BibleVerse $verse, string $seed): array
    {
        $subject = $this->subjectOf($verse);

        return $this->draft('identify_book', $subject, [], BibleReference::bookName($verse->book), $this->otherBooks($verse->book, $seed.$subject), $verse->text, $verse->reference(), true);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function identifyChapter(BibleVerse $verse, string $seed): ?array
    {
        [$book, , $chapters] = BibleReference::books()[$verse->book - 1];

        if ($chapters < 4) {
            return null;
        }

        $subject = $this->subjectOf($verse);
        $others = array_filter(range(1, $chapters), fn (int $chapter): bool => $chapter !== $verse->chapter);

        return $this->draft('identify_chapter', $subject, ['book' => $book], (string) $verse->chapter, DeterministicOrder::sort($others, $seed.$subject), $verse->text, $verse->reference(), true);
    }

    /**
     * @return array<string, mixed>
     */
    private function identifyReference(BibleVerse $verse, string $seed): array
    {
        $subject = $this->subjectOf($verse);
        $others = array_map(
            fn (string $book): string => "{$book} {$verse->chapter}:{$verse->verse}",
            $this->otherBooks($verse->book, $seed.$subject.'reference'),
        );

        return $this->draft('identify_reference', $subject, [], $verse->reference(), $others, $verse->text, $verse->reference(), true);
    }

    /**
     * Blank out the most distinctive word; wrong answers are similar words from the same book.
     *
     * @return array<string, mixed>|null
     */
    private function completeVerse(BibleVerse $verse, string $seed): ?array
    {
        $subject = $this->subjectOf($verse);
        $words = $this->words($verse->text);
        $lower = array_count_values(array_map('mb_strtolower', $words));
        $candidates = array_values(array_filter($words, fn (string $word): bool => $this->isContentWord($word) && $lower[mb_strtolower($word)] === 1));

        if ($candidates === []) {
            return null;
        }

        $ordered = DeterministicOrder::sort($candidates, $seed.$subject);
        usort($ordered, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        $answer = $ordered[0];

        $capitalised = fn (string $word): bool => mb_strtoupper(mb_substr($word, 0, 1)) === mb_substr($word, 0, 1);
        $pool = [];

        foreach ($this->scripture->verses()->where('book', $verse->book)->whereKeyNot($verse->id)->orderBy('id')->limit(600)->pluck('text') as $text) {
            foreach ($this->words($text) as $word) {
                if ($this->isContentWord($word) && ! isset($lower[mb_strtolower($word)]) && $capitalised($word) === $capitalised($answer) && abs(mb_strlen($word) - mb_strlen($answer)) <= 3) {
                    $pool[mb_strtolower($word)] = $word;
                }
            }
        }

        if (count($pool) < 3) {
            return null;
        }

        $passage = preg_replace('/(?<![\p{L}\'’-])'.preg_quote($answer, '/').'(?![\p{L}\'’-])/u', self::BLANK, $verse->text, 1);

        return $this->draft('complete_verse', $subject, ['reference' => $verse->reference()], $answer, DeterministicOrder::sort(array_values($pool), $seed.$subject.'words'), $passage, $verse->reference(), true);
    }

    /**
     * @return list<string>
     */
    private function words(string $text): array
    {
        preg_match_all('/\p{L}+(?:[\'’-]\p{L}+)*/u', $text, $matches);

        return $matches[0];
    }

    private function isContentWord(string $word): bool
    {
        return mb_strlen($word) >= 4 && ! in_array(mb_strtolower($word), config('bible.stop_words'), true);
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function characterEvents(string $seed): iterable
    {
        $characters = BibleCharacter::query()->approved()->get();
        $names = $characters->pluck('name');

        foreach (DeterministicOrder::sort($characters, $seed.'events', fn ($c): string => (string) $c->id) as $character) {
            $others = DeterministicOrder::sort($names->reject(fn (string $name): bool => $name === $character->name), $seed.$character->id);

            if (count($others) < 3) {
                return;
            }

            foreach ($character->events as $number => $event) {
                yield $this->draft('character_event', "{$character->id}.{$number}", ['event' => $event['description']], $character->name, $others, reference: $event['reference'], difficulty: $character->difficulty);
            }
        }
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function characterIdentities(string $seed): iterable
    {
        $characters = BibleCharacter::query()->approved()->get();
        $names = $characters->pluck('name');

        foreach (DeterministicOrder::sort($characters, $seed.'identity', fn ($c): string => (string) $c->id) as $character) {
            $others = DeterministicOrder::sort($names->reject(fn (string $name): bool => $name === $character->name), $seed.$character->id);

            if (count($others) >= 3) {
                yield $this->draft('character_identity', (string) $character->id, ['identity' => $character->identity], $character->name, $others, reference: $character->references[0] ?? null);
            }
        }
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function quotes(string $seed): iterable
    {
        $quotes = BibleQuote::query()->approved()->get();
        $speakers = $quotes->pluck('speaker')->concat(BibleCharacter::query()->approved()->pluck('name'))->unique();

        foreach (DeterministicOrder::sort($quotes, $seed.'quotes', fn ($q): string => (string) $q->id) as $quote) {
            $others = DeterministicOrder::sort($speakers->reject(fn (string $name): bool => $name === $quote->speaker), $seed.$quote->id);
            $verse = $this->scripture->find($quote->reference);

            if (count($others) >= 3 && $verse !== null && str_contains($verse->text, $quote->excerpt)) {
                yield $this->draft('who_said', (string) $quote->id, [], $quote->speaker, $others, $quote->excerpt, $quote->reference, true, $quote->difficulty);
            }
        }
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function facts(string $seed): iterable
    {
        foreach (DeterministicOrder::sort(BibleFact::query()->approved()->get(), $seed.'facts', fn ($f): string => (string) $f->id) as $fact) {
            yield $this->draft('fact', (string) $fact->id, ['statement' => $fact->statement], $fact->is_true ? 'True' : 'False', [], reference: $fact->reference, difficulty: $fact->difficulty);
        }
    }
}
