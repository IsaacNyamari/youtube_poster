<?php

namespace App\Models;

use App\Models\Concerns\CuratedRecord;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $speaker
 * @property string $reference
 * @property string $excerpt
 * @property string $difficulty
 * @property string $status
 */
#[Fillable(['speaker', 'reference', 'excerpt', 'difficulty', 'status'])]
class BibleQuote extends Model
{
    use CuratedRecord;
}
