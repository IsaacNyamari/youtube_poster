<?php

namespace App\Models;

use App\Models\Concerns\CuratedRecord;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string|null $topic
 * @property list<string> $references
 * @property string $status
 */
#[Fillable(['name', 'topic', 'references', 'status'])]
class BibleCollection extends Model
{
    use CuratedRecord;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['references' => 'array'];
    }
}
