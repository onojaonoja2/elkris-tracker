<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait HasFinanceApproval
{
    public function isPendingApproval(): bool
    {
        return $this->isDraft();
    }

    public function approvalStatusLabel(): string
    {
        return $this->isDraft() ? 'Draft' : $this->status->getLabel();
    }

    public function approvalStatusColor(): string
    {
        return $this->isDraft() ? 'gray' : $this->status->color();
    }

    public function scopePendingApproval(Builder $query): Builder
    {
        return $query->where('status', 'draft');
    }
}
