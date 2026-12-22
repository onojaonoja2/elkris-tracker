<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait HasReviewFlags
{
    public function scopeFlagged(Builder $query): Builder
    {
        return $query->whereNotNull('flagged_at')->whereNull('flag_resolved_at');
    }

    public function isFlagged(): bool
    {
        return $this->flagged_at !== null && $this->flag_resolved_at === null;
    }

    public function flaggedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'flagged_by');
    }

    public function flagResolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'flag_resolved_by');
    }
}
