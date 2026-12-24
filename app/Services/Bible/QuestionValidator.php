<?php

namespace App\Services\Bible;

use App\Models\BibleCharacter;
use App\Models\BibleFact;
use App\Models\BibleQuestion;
use App\Models\BibleQuote;

/**
 * Checks a question against the stored text, the canon or its curated record, independently of how it was built.
 */
class QuestionValidator
{
    public function __construct(private Scripture $scripture) {}

    /**
     * @return list<string> Problems found; an empty list means the question is sound.
     */
    public function errors(BibleQuestion $question): array
    {
        $errors = [];
        $options = $question->options;
        $expected = in_array($question->answer, ['True', 'False'], true) ? 2 : 4;

        if (count($options) !== $expected || count(array_unique(array_map('mb_strtolower', $options))) !== $expected) {
            $errors[] = "The question needs {$expected} different options.";
        }

        if (! in_array($question->answer, $options, true)) {
            $errors[] = 'The correct answer is not one of the options.';
        }

        if ($question->translation_id !== null && $question->translation_id !== $this->scripture->translation()?->id) {
            $errors[] = 'The question was built from a translation that is not in use.';

            return $errors;
        }

        if (! $this->answerIsVerified($question)) {
            $errors[] = 'The answer could not be verified against Scripture or an approved record.';
        }

        return $errors;
    }

    private function answerIsVerified(BibleQuestion $question): bool
    {
        $books = array_column(config('bible.books'), 0);
        $subject = $question->subject;
        $bookIndex = str_starts_with($subject, 'book:') ? (int) substr($subject, 5) - 1 : null;

        return match ($question->template) {
            'book_after' => ($books[$bookIndex + 1] ?? null) === $question->answer,
            'book_before' => ($books[$bookIndex - 1] ?? null) === $question->answer,
            'book_position' => ($books[$bookIndex] ?? null) === $question->answer,
            'book_total' => ['the Old Testament' => '39', 'the New Testament' => '27', 'the whole Bible' => '66'][$subject] === $question->answer,
            'book_testament' => (str_contains($question->prompt, 'in the '.ucfirst(config('bible.books')[$bookIndex][1]).' Testament') ? 'True' : 'False') === $question->answer,
            'chapter_count' => (string) $this->scripture->verses()->where('book', $bookIndex + 1)->distinct()->count('chapter') === $question->answer,
            'verse_count' => $this->verseCountMatches($question),
            'identify_book', 'identify_chapter', 'identify_reference', 'complete_verse' => $this->verseMatches($question),
            'character_event', 'character_identity' => $this->characterMatches($question),
            'who_said' => $this->quoteMatches($question),
            'fact' => $this->factMatches($question),
            default => false,
        };
    }

    private function verseCountMatches(BibleQuestion $question): bool
    {
        [$book, $chapter] = array_map('intval', explode('.', $question->subject));

        return (string) $this->scripture->verses()->where(['book' => $book, 'chapter' => $chapter])->count() === $question->answer;
    }

    private function verseMatches(BibleQuestion $question): bool
    {
        $verse = $question->reference ? $this->scripture->find($question->reference) : null;

        if ($verse === null) {
            return false;
        }

        if ($question->template === 'complete_verse') {
            return str_replace(QuestionTemplates::BLANK, $question->answer, (string) $question->passage) === $verse->text;
        }

        return $question->passage === $verse->text && $question->answer === match ($question->template) {
            'identify_book' => BibleReference::bookName($verse->book),
            'identify_chapter' => (string) $verse->chapter,
            default => $verse->reference(),
        };
    }

    private function characterMatches(BibleQuestion $question): bool
    {
        $character = BibleCharacter::query()->approved()->find((int) $question->subject);

        return $character !== null && $character->name === $question->answer && $this->scripture->find((string) $question->reference) !== null;
    }

    private function quoteMatches(BibleQuestion $question): bool
    {
        $quote = BibleQuote::query()->approved()->find((int) $question->subject);
        $verse = $quote ? $this->scripture->find($quote->reference) : null;

        return $verse !== null && $quote->speaker === $question->answer && $question->passage === $quote->excerpt && str_contains($verse->text, $quote->excerpt);
    }

    private function factMatches(BibleQuestion $question): bool
    {
        $fact = BibleFact::query()->approved()->find((int) $question->subject);

        return $fact !== null && ($fact->is_true ? 'True' : 'False') === $question->answer && $this->scripture->find($fact->reference) !== null;
    }
}
