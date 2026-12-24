<?php

namespace App\Services\Bible;

use App\Models\BibleTranslation;
use App\Models\BibleVerse;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read access to the stored text of the translation in use.
 */
class Scripture
{
    public function translation(): ?BibleTranslation
    {
        return BibleTranslation::active();
    }

    /**
     * @return Builder<BibleVerse>
     */
    public function verses(): Builder
    {
        return BibleVerse::query()->where('translation_id', $this->translation()?->id);
    }

    public function find(string $reference): ?BibleVerse
    {
        $parts = BibleReference::parse($reference);

        return $parts === null ? null : $this->verses()->where($parts)->first();
    }

    /**
     * True when no other verse reads the same, starts the same or ends the same, so it points to one place only.
     */
    public function isDistinctive(BibleVerse $verse): bool
    {
        return ! $this->verses()
            ->whereKeyNot($verse->id)
            ->where(fn (Builder $query) => $query->where('text_hash', $verse->text_hash)
                ->orWhere('opening_hash', $verse->opening_hash)
                ->orWhere('closing_hash', $verse->closing_hash))
            ->exists();
    }
}
