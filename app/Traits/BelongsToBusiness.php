<?php

namespace App\Traits;

use App\Business;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Reusable tenant-ownership trait for VendifyERP Eloquent models.
 * Provides consistent business_id scoping and ownership assertions.
 */
trait BelongsToBusiness
{
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class, 'business_id');
    }

    public function scopeForBusiness(Builder $query, int $businessId): Builder
    {
        return $query->where($this->qualifyColumn('business_id'), $businessId);
    }

    public function belongsToBusiness(int $businessId): bool
    {
        return (int) $this->getAttribute('business_id') === $businessId;
    }
}
