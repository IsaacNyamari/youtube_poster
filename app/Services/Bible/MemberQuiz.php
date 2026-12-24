<?php

namespace App\Services\Bible;

use App\Models\BibleQuestion;
use App\Models\BibleQuizAttempt;
use RuntimeException;

/**
 * Quizzes taken by members inside the app. Scoring happens here, from the stored copy of each question.
 */
class MemberQuiz
{
    public function __construct(private QuizEngine $engine) {}

    public function start(int $userId, ?string $category, ?string $difficulty, int $count): BibleQuizAttempt
    {
        $past = BibleQuizAttempt::query()->withoutGlobalScopes()->where('user_id', $userId)->get(['questions']);
        $timesAsked = $past->flatMap(fn (BibleQuizAttempt $attempt) => array_column($attempt->questions, 'id'))->countBy();
        $seed = "member|{$userId}|{$past->count()}";

        $pool = fn () => BibleQuestion::query()->usable()
            ->when($category, fn ($query) => $query->where('category', $category))
            ->when($difficulty, fn ($query) => $query->where('difficulty', $difficulty))
            ->get();

        $questions = $pool();
        $unseen = $questions->reject(fn (BibleQuestion $question): bool => isset($timesAsked[$question->id]))->count();

        if ($unseen < $count) {
            $this->engine->generate($count - $unseen, $seed, $category, $difficulty);
            $questions = $pool();
        }

        $chosen = collect(DeterministicOrder::sort($questions, $seed, fn (BibleQuestion $question): string => $question->hash))
            ->sortBy(fn (BibleQuestion $question): int => $timesAsked[$question->id] ?? 0)
            ->take($count)
            ->values();

        if ($chosen->isEmpty()) {
            throw new RuntimeException('No questions are available for that choice yet.');
        }

        return BibleQuizAttempt::create([
            'user_id' => $userId,
            'total' => $chosen->count(),
            'questions' => $chosen->map(fn (BibleQuestion $question): array => [
                'id' => $question->id,
                'prompt' => $question->prompt,
                'passage' => $question->passage,
                'options' => in_array($question->answer, ['True', 'False'], true)
                    ? $question->options
                    : DeterministicOrder::sort($question->options, $seed.$question->hash),
                'answer' => $question->answer,
                'reference' => $question->reference,
            ])->all(),
        ]);
    }

    /**
     * @param  array<int|string, string>  $answers  Chosen option per question position.
     */
    public function submit(BibleQuizAttempt $attempt, array $answers): BibleQuizAttempt
    {
        if ($attempt->completed_at !== null) {
            return $attempt;
        }

        $score = 0;
        $recorded = [];

        foreach ($attempt->questions as $position => $question) {
            $recorded[$position] = $answers[$position] ?? null;
            $score += $recorded[$position] === $question['answer'] ? 1 : 0;
        }

        $attempt->update(['answers' => $recorded, 'score' => $score, 'completed_at' => now()]);

        return $attempt;
    }
}
