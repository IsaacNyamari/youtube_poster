<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Services\Shorts\Module;
use App\Services\Shorts\PuzzleTopics;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $user_id
 */
#[Fillable([
    'user_id',
    'title', 'description', 'tags', 'puzzle_hash', 'topic', 'question', 'answer', 'pattern', 'base_number', 'odd_number',
    'grid_rows', 'grid_cols', 'answer_row', 'answer_col', 'style', 'audio_track_id',
    'file_path', 'thumbnail_path', 'duration', 'file_size', 'render_status', 'render_error',
    'publish_status', 'scheduled_at', 'published_at', 'youtube_video_id',
    'upload_session_uri', 'upload_attempts', 'publish_error', 'bible_question_id', 'bible_daily_verse_id',
])]
class Video extends Model
{
    use BelongsToTenant, HasFactory;

    public const RENDER_PENDING = 'pending';

    public const RENDER_RENDERING = 'rendering';

    public const RENDER_READY = 'ready';

    public const RENDER_FAILED = 'failed';

    public const PUBLISH_PENDING = 'pending';

    public const PUBLISH_SCHEDULED = 'scheduled';

    public const PUBLISH_PUBLISHING = 'publishing';

    public const PUBLISH_PUBLISHED = 'published';

    public const PUBLISH_FAILED = 'failed';

    /**
     * @var array<string, string>
     */
    protected $attributes = ['topic' => PuzzleTopics::ODD_ONE_OUT];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'style' => 'array',
            'duration' => 'float',
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function audioTrack(): BelongsTo
    {
        return $this->belongsTo(AudioTrack::class);
    }

    public function scopeReady(Builder $query): Builder
    {
        return $query->where('render_status', self::RENDER_READY);
    }

    /**
     * @param  Builder<Video>  $query
     * @return Builder<Video>
     */
    public function scopeForModule(Builder $query, string $module): Builder
    {
        return $query->whereIn('topic', Module::topics($module));
    }

    public function isMath(): bool
    {
        return isset(PuzzleTopics::MATH[$this->topic]);
    }

    public function isBible(): bool
    {
        return isset(PuzzleTopics::BIBLE[$this->topic]);
    }

    public function topicLabel(): string
    {
        return PuzzleTopics::label($this->topic);
    }

    public function answerText(): string
    {
        return (string) ($this->isMath() || $this->isBible() ? ($this->answer ?? '—') : $this->odd_number);
    }

    /**
     * What the answer belongs to, for lists: the question, or the number it hides among.
     */
    public function puzzleSummary(): string
    {
        return $this->isMath() || $this->isBible()
            ? $this->topicLabel().': '.str_replace("\n", ' ', (string) $this->question)
            : __('among').' '.$this->base_number;
    }

    public function isReady(): bool
    {
        return $this->render_status === self::RENDER_READY && $this->file_path !== null;
    }

    public function youtubeUrl(): ?string
    {
        return $this->youtube_video_id ? 'https://www.youtube.com/shorts/'.$this->youtube_video_id : null;
    }

    public function deleteFiles(): void
    {
        $disk = Storage::disk(config('shorts.disk'));

        foreach ([$this->file_path, $this->thumbnail_path] as $path) {
            if ($path) {
                $disk->delete($path);
            }
        }
    }

    protected static function booted(): void
    {
        // Publishing history and failures of Bible videos.
        static::updated(function (Video $video): void {
            if (! $video->isBible()) {
                return;
            }

            if ($video->wasChanged('publish_status') && $video->publish_status === self::PUBLISH_PUBLISHED) {
                BibleLog::record('published', $video->title, $video->user_id, $video->id);
            } elseif ($video->wasChanged('publish_status') && $video->publish_status === self::PUBLISH_FAILED) {
                BibleLog::record('failed', "{$video->title}: {$video->publish_error}", $video->user_id, $video->id);
            } elseif ($video->wasChanged('render_status') && $video->render_status === self::RENDER_FAILED) {
                BibleLog::record('failed', "{$video->title}: {$video->render_error}", $video->user_id, $video->id);
            }
        });

        static::deleted(function (Video $video): void {
            $video->deleteFiles();
        });
    }
}
