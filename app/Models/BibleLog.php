<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'video_id', 'event', 'message'])]
class BibleLog extends Model
{
    public static function record(string $event, string $message, ?int $userId = null, ?int $videoId = null): self
    {
        return self::create([
            'event' => $event,
            'message' => mb_substr($message, 0, 2000),
            'user_id' => $userId,
            'video_id' => $videoId,
        ]);
    }
}
