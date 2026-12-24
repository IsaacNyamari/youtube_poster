<?php

namespace App\Services\Bible;

use App\Models\BibleLog;
use App\Models\BibleQuestion;

/**
 * Creates new, validated, never-repeated questions from the templates.
 */
class QuizEngine
{
    public function __construct(
        private QuestionTemplates $templates,
        private QuestionValidator $validator,
        private Scripture $scripture,
    ) {}

    /**
     * Save up to $count new questions, taking the matching templates in turn.
     *
     * @return list<BibleQuestion>
     */
    public function generate(int $count, string $seed, ?string $category = null, ?string $difficulty = null): array
    {
        if ($this->scripture->translation() === null) {
            return [];
        }

        $sources = [];

        foreach (DeterministicOrder::sort(array_map(strval(...), array_keys(config('bible.templates'))), $seed) as $template) {
            if ($category === null || config("bible.templates.{$template}.category") === $category) {
                $sources[$template] = $this->fresh($template, $seed, $difficulty);
            }
        }

        $created = [];

        while (count($created) < $count && $sources !== []) {
            foreach ($sources as $template => $source) {
                if (count($created) >= $count) {
                    break;
                }

                if (! $source->valid()) {
                    unset($sources[$template]);

                    continue;
                }

                $question = BibleQuestion::query()->firstOrCreate(['hash' => $source->current()['hash']], $source->current());

                if ($question->wasRecentlyCreated) {
                    $created[] = $question;
                }

                $source->next();
            }
        }

        return $created;
    }

    /**
     * Candidates of one template that are not stored yet and pass validation.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    private function fresh(string $template, string $seed, ?string $difficulty): \Generator
    {
        foreach ($this->templates->candidates($template, $seed) as $draft) {
            if (($difficulty !== null && $draft['difficulty'] !== $difficulty) || BibleQuestion::query()->where('hash', $draft['hash'])->exists()) {
                continue;
            }

            $errors = $this->validator->errors(new BibleQuestion($draft));

            if ($errors === []) {
                yield $draft;
            } else {
                BibleLog::record('rejected', "{$template} {$draft['subject']}: ".implode(' ', $errors));
            }
        }
    }
}
