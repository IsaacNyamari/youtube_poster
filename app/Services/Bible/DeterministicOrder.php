<?php

namespace App\Services\Bible;

/**
 * A shuffle that always gives the same result for the same seed.
 */
class DeterministicOrder
{
    /**
     * @template T
     *
     * @param  iterable<T>  $items
     * @param  (callable(T): string)|null  $key
     * @return list<T>
     */
    public static function sort(iterable $items, string $seed, ?callable $key = null): array
    {
        $ranked = [];

        foreach ($items as $item) {
            $ranked[] = [sha1($seed.'|'.($key ? $key($item) : $item)), $item];
        }

        usort($ranked, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_column($ranked, 1);
    }
}
