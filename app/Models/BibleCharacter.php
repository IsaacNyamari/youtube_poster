<?php

namespace App\Models;

use App\Models\Concerns\CuratedRecord;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $identity
 * @property list<string> $references
 * @property list<string> $facts
 * @property list<array{description: string, reference: string}> $events
 * @property string $difficulty
 * @property string $status
 */
#[Fillable(['name', 'identity', 'references', 'facts', 'events', 'difficulty', 'status'])]
class BibleCharacter extends Model
{
    use CuratedRecord;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['references' => 'array', 'facts' => 'array', 'events' => 'array'];
    }
}
