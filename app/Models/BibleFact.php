<?php

namespace App\Models;

use App\Models\Concerns\CuratedRecord;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $statement
 * @property bool $is_true
 * @property string $reference
 * @property string $difficulty
 * @property string $status
 */
#[Fillable(['statement', 'is_true', 'reference', 'difficulty', 'status'])]
class BibleFact extends Model
{
    use CuratedRecord;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_true' => 'boolean'];
    }
}
