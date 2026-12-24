<?php

namespace App\Services\Bible;

use App\Models\BibleQuestion;
use App\Models\BibleTranslation;
use App\Models\BibleVerse;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads a translation from a local file. Accepted layouts:
 *  - verse-per-line text (.txt) as published by eBible.org, e.g. "GEN 1:1 In the beginning...";
 *  - CSV with a header row: book, chapter, verse, text (book is a name or a number 1-66);
 *  - JSON list of {"book", "chapter", "verse", "text"} objects;
 *  - JSON list of 66 books in canonical order, each {"chapters": [["verse 1", ...], ...]};
 *  - JSON {"books": [{"name", "chapters": [{"chapter", "verses": [{"verse", "text"}]}]}]}.
 */
class BibleImporter
{
    /**
     * Book codes of verse-per-line files, in canonical order.
     */
    private const VPL_BOOKS = [
        'GEN', 'EXO', 'LEV', 'NUM', 'DEU', 'JOS', 'JDG', 'RUT', '1SA', '2SA', '1KI', '2KI', '1CH', '2CH', 'EZR', 'NEH',
        'EST', 'JOB', 'PSA', 'PRO', 'ECC', 'SOL', 'ISA', 'JER', 'LAM', 'EZE', 'DAN', 'HOS', 'JOE', 'AMO', 'OBA', 'JON',
        'MIC', 'NAH', 'HAB', 'ZEP', 'HAG', 'ZEC', 'MAL', 'MAT', 'MAR', 'LUK', 'JOH', 'ACT', 'ROM', '1CO', '2CO', 'GAL',
        'EPH', 'PHI', 'COL', '1TH', '2TH', '1TI', '2TI', 'TIT', 'PHM', 'HEB', 'JAM', '1PE', '2PE', '1JO', '2JO', '3JO',
        'JUD', 'REV',
    ];

    /**
     * @return int The number of verses stored.
     */
    public function import(string $path, string $code, string $name, bool $allowPartial = false): int
    {
        if (! is_file($path)) {
            throw new RuntimeException("File not found: {$path}");
        }

        $verses = [];

        foreach ($this->rows($path) as [$book, $chapter, $verse, $text]) {
            $number = is_numeric($book) ? (int) $book : BibleReference::bookNumber((string) $book);
            $text = $this->clean((string) $text);

            if ($number === null || $number < 1 || $number > 66 || (int) $chapter < 1 || (int) $verse < 1) {
                throw new RuntimeException("Unrecognised reference: {$book} {$chapter}:{$verse}");
            }

            // Some files run margin notes into the verse ("...of the LORD: Heb. ..."), which would be quoted as Scripture.
            if (preg_match('/\b(Heb|Chald)\.|…\s*:/u', $text)) {
                throw new RuntimeException("{$book} {$chapter}:{$verse} contains translators' notes mixed into the text. Use a file with clean verse text.");
            }

            if ($text !== '') {
                $verses["{$number}.{$chapter}.{$verse}"] = [$number, (int) $chapter, (int) $verse, $text];
            }
        }

        if ($verses === []) {
            throw new RuntimeException('The file contains no verses.');
        }

        if (! $allowPartial) {
            $this->assertComplete($verses);
        }

        return DB::transaction(function () use ($verses, $code, $name): int {
            $translation = BibleTranslation::query()->updateOrCreate(['code' => strtoupper($code)], ['name' => $name]);

            // Re-importing replaces the text, so questions built from the old text are dropped.
            BibleQuestion::query()->where('translation_id', $translation->id)->delete();
            BibleVerse::query()->where('translation_id', $translation->id)->delete();

            foreach (array_chunk($verses, 500) as $chunk) {
                BibleVerse::query()->insert(array_map(fn (array $row): array => [
                    'translation_id' => $translation->id,
                    'book' => $row[0],
                    'chapter' => $row[1],
                    'verse' => $row[2],
                    'text' => $row[3],
                    ...self::fingerprints($row[3]),
                ], $chunk));
            }

            if (BibleTranslation::active() === null) {
                $translation->update(['is_active' => true]);
            }

            return count($verses);
        });
    }

    /**
     * @return array{text_hash: string, opening_hash: string, closing_hash: string}
     */
    public static function fingerprints(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return [
            'text_hash' => sha1(implode(' ', $words)),
            'opening_hash' => sha1(implode(' ', array_slice($words, 0, 8))),
            'closing_hash' => sha1(implode(' ', array_slice($words, -8))),
        ];
    }

    /**
     * Remove translators' margin notes ("{word: Heb. ...}"), keep the words printed in italics, drop paragraph marks.
     * Apostrophes are made plain so that quotations typed by an administrator match.
     */
    private function clean(string $text): string
    {
        $text = preg_replace(['/\{[^{}]*:[^{}]*\}/u', '/[{}\[\]¶]/u', '/\s+/u'], ['', '', ' '], $text) ?? $text;

        return trim(str_replace('’', "'", $text));
    }

    /**
     * @return iterable<array{0: int|string, 1: int|string, 2: int|string, 3: string}>
     */
    private function rows(string $path): iterable
    {
        if (str_ends_with(strtolower($path), '.csv')) {
            yield from $this->csvRows($path);

            return;
        }

        if (str_ends_with(strtolower($path), '.txt')) {
            yield from $this->vplRows($path);

            return;
        }

        $data = json_decode(ltrim((string) file_get_contents($path), "\xEF\xBB\xBF"), true);

        if (! is_array($data)) {
            throw new RuntimeException('The file is not valid JSON or CSV.');
        }

        $books = $data['books'] ?? $data;

        foreach (array_values($books) as $index => $entry) {
            if (isset($entry['text'])) {
                yield [$entry['book'], $entry['chapter'], $entry['verse'], $entry['text']];

                continue;
            }

            foreach (array_values($entry['chapters'] ?? []) as $chapterIndex => $chapter) {
                foreach (array_values($chapter['verses'] ?? $chapter) as $verseIndex => $verse) {
                    yield [
                        $index + 1,
                        $chapter['chapter'] ?? $chapterIndex + 1,
                        $verse['verse'] ?? $verseIndex + 1,
                        is_array($verse) ? $verse['text'] : $verse,
                    ];
                }
            }
        }
    }

    /**
     * @return iterable<array{0: int, 1: string, 2: string, 3: string}>
     */
    private function vplRows(string $path): iterable
    {
        foreach (new \SplFileObject($path) as $number => $line) {
            $line = trim((string) $line, " \r\n\xEF\xBB\xBF");

            if ($line === '') {
                continue;
            }

            $book = preg_match('/^(\S{3}) (\d+):(\d+) (.*)$/u', $line, $match) ? array_search($match[1], self::VPL_BOOKS, true) : false;

            if ($book === false) {
                throw new RuntimeException('Line '.($number + 1).' is not a "GEN 1:1 text" verse line.');
            }

            yield [$book + 1, $match[2], $match[3], $match[4]];
        }
    }

    /**
     * @return iterable<array{0: string, 1: string, 2: string, 3: string}>
     */
    private function csvRows(string $path): iterable
    {
        $handle = fopen($path, 'r') ?: throw new RuntimeException("Cannot read {$path}");

        try {
            $header = array_map(fn ($column): string => strtolower(trim((string) $column, " \xEF\xBB\xBF")), fgetcsv($handle, escape: '') ?: []);

            if (array_diff(['book', 'chapter', 'verse', 'text'], $header) !== []) {
                throw new RuntimeException('The CSV needs the columns book, chapter, verse and text.');
            }

            while (($line = fgetcsv($handle, escape: '')) !== false) {
                if (count($line) === count($header)) {
                    $row = array_combine($header, $line);

                    yield [$row['book'], $row['chapter'], $row['verse'], $row['text']];
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  array<string, array{0: int, 1: int, 2: int, 3: string}>  $verses
     */
    private function assertComplete(array $verses): void
    {
        $chapters = [];

        foreach ($verses as [$book, $chapter]) {
            $chapters[$book][$chapter] = true;
        }

        foreach (config('bible.books') as $index => [$name, , $expected]) {
            $found = array_keys($chapters[$index + 1] ?? []);

            if (count($found) !== $expected || max($found ?: [0]) !== $expected) {
                throw new RuntimeException("Incomplete Bible: {$name} has ".count($found)." of {$expected} chapters. Use --partial to import anyway.");
            }
        }
    }
}
