<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * A hand-curated record that is only used once an administrator has approved it.
 */
trait CuratedRecord
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public function initializeCuratedRecord(): void
    {
        $this->attributes['status'] ??= self::PENDING;
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', self::APPROVED);
    }

    public function isApproved(): bool
    {
        return $this->status === self::APPROVED;
    }
}
