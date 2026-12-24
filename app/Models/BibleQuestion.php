<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $translation_id
 * @property string $template
 * @property string $category
 * @property string $difficulty
 * @property string $prompt
 * @property string|null $passage
 * @property list<string> $options
 * @property string $answer
 * @property string|null $reference
 * @property string $subject
 * @property string $hash
 * @property string $status
 */
#[Fillable(['translation_id', 'template', 'category', 'difficulty', 'prompt', 'passage', 'options', 'answer', 'reference', 'subject', 'hash', 'status'])]
class BibleQuestion extends Model
{
    public const APPROVED = 'approved';

    public const DISABLED = 'disabled';

    /**
     * @var array<string, string>
     */
    protected $attributes = ['status' => self::APPROVED];

    /**
     * Approved questions that are correct for the translation in use (or do not depend on one).
     *
     * @param  Builder<BibleQuestion>  $query
     * @return Builder<BibleQuestion>
     */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->where('status', self::APPROVED)
            ->where(fn (Builder $q) => $q->whereNull('translation_id')->orWhere('translation_id', BibleTranslation::active()?->id));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['options' => 'array'];
    }
}
