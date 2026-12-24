<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property list<array{id: int, prompt: string, passage: string|null, options: list<string>, answer: string, reference: string|null}> $questions
 * @property array<int, string|null>|null $answers
 * @property int|null $score
 * @property int $total
 * @property Carbon|null $completed_at
 */
#[Fillable(['user_id', 'questions', 'answers', 'score', 'total', 'completed_at'])]
class BibleQuizAttempt extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['questions' => 'array', 'answers' => 'array', 'completed_at' => 'datetime'];
    }
}
