<?php

namespace App\Services\Bible;

use InvalidArgumentException;

/**
 * Book names and references such as "1 Samuel 17:50".
 */
class BibleReference
{
    private const ALIASES = ['psalm' => 'psalms', 'song of songs' => 'song of solomon', 'canticles' => 'song of solomon', 'revelations' => 'revelation', 'revelation of john' => 'revelation'];

    /**
     * @return list<array{0: string, 1: string, 2: int}>
     */
    public static function books(): array
    {
        return array_values(config('bible.books'));
    }

    public static function bookName(int $book): string
    {
        return self::books()[$book - 1][0] ?? throw new InvalidArgumentException("There is no book number {$book}.");
    }

    public static function bookNumber(string $name): ?int
    {
        $wanted = strtolower(trim(preg_replace('/\s+/', ' ', $name) ?? ''));
        $wanted = preg_replace(['/^iii /', '/^ii /', '/^i /'], ['3 ', '2 ', '1 '], $wanted) ?? $wanted;
        $wanted = self::ALIASES[$wanted] ?? $wanted;

        foreach (config('bible.books') as $index => [$book]) {
            if (strtolower($book) === $wanted) {
                return $index + 1;
            }
        }

        return null;
    }

    /**
     * @return array{book: int, chapter: int, verse: int}|null
     */
    public static function parse(string $reference): ?array
    {
        if (! preg_match('/^\s*(.+?)\s+(\d{1,3}):(\d{1,3})\s*$/', $reference, $match)) {
            return null;
        }

        $book = self::bookNumber($match[1]);

        return $book === null ? null : ['book' => $book, 'chapter' => (int) $match[2], 'verse' => (int) $match[3]];
    }

    public static function format(int $book, int $chapter, int $verse): string
    {
        return self::bookName($book)." {$chapter}:{$verse}";
    }
}
