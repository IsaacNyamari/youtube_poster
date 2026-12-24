<?php

namespace App\Services\Bible;

use App\Models\BibleCharacter;
use App\Models\BibleCollection;
use App\Models\BibleFact;
use App\Models\BibleQuestion;
use App\Models\BibleQuote;
use App\Models\Video;
use Illuminate\Database\Eloquent\Model;

/**
 * Verifies curated records before approval and withdraws content built from records that change.
 */
class CuratedContent
{
    private const TEMPLATES = [
        BibleCharacter::class => ['character_event', 'character_identity'],
        BibleQuote::class => ['who_said'],
        BibleFact::class => ['fact'],
    ];

    public function __construct(private Scripture $scripture) {}

    /**
     * @return list<string> Why the record cannot be approved; empty when it can.
     */
    public function errors(Model $record): array
    {
        if ($this->scripture->translation() === null) {
            return ['Import a Bible translation first, so references can be checked.'];
        }

        $references = match (true) {
            $record instanceof BibleCharacter => [...$record->references, ...array_column($record->events, 'reference')],
            $record instanceof BibleCollection => $record->references,
            $record instanceof BibleQuote, $record instanceof BibleFact => [$record->reference],
            default => [],
        };

        $errors = [];

        foreach (array_unique($references) as $reference) {
            if ($this->scripture->find((string) $reference) === null) {
                $errors[] = "No such verse: {$reference}";
            }
        }

        if ($references === []) {
            $errors[] = 'Add at least one Bible reference.';
        }

        if ($record instanceof BibleQuote && $errors === [] && ! str_contains($this->scripture->find($record->reference)->text, $record->excerpt)) {
            $errors[] = "The quotation is not worded like that in {$record->reference} ({$this->scripture->translation()->code}).";
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    public function approve(Model $record): array
    {
        $errors = $this->errors($record);

        if ($errors === []) {
            $record->update(['status' => 'approved']);
        }

        return $errors;
    }

    /**
     * Delete the questions built from a curated record, along with their unpublished videos.
     */
    public function withdraw(Model $record): void
    {
        $templates = self::TEMPLATES[$record::class] ?? [];

        BibleQuestion::query()
            ->whereIn('template', $templates)
            ->where(fn ($query) => $query->where('subject', (string) $record->getKey())->orWhere('subject', 'like', $record->getKey().'.%'))
            ->get()
            ->each(function (BibleQuestion $question): void {
                $this->removeUnpublishedVideos($question);
                $question->delete();
            });
    }

    public function removeUnpublishedVideos(BibleQuestion $question): void
    {
        Video::query()
            ->withoutGlobalScopes()
            ->where('bible_question_id', $question->id)
            ->whereNotIn('publish_status', [Video::PUBLISH_PUBLISHING, Video::PUBLISH_PUBLISHED])
            ->get()
            ->each->delete();
    }
}
