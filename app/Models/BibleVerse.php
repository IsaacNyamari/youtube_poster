<?php

namespace App\Models;

use App\Services\Bible\BibleReference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $book
 * @property int $chapter
 * @property int $verse
 * @property string $text
 * @property string $text_hash
 * @property string $opening_hash
 * @property string $closing_hash
 */
#[Fillable(['translation_id', 'book', 'chapter', 'verse', 'text', 'text_hash', 'opening_hash', 'closing_hash'])]
class BibleVerse extends Model
{
    public $timestamps = false;

    public function reference(): string
    {
        return BibleReference::format($this->book, $this->chapter, $this->verse);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['book' => 'integer', 'chapter' => 'integer', 'verse' => 'integer'];
    }
}
