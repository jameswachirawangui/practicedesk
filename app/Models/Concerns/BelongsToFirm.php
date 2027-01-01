<?php

namespace App\Models\Concerns;

use App\Models\Firm;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Keeps each firm's records apart. Every query is limited to the current firm,
 * and when no firm is set the query returns nothing instead of everything.
 */
trait BelongsToFirm
{
    protected static function bootBelongsToFirm(): void
    {
        static::addGlobalScope('firm', function (Builder $q) {
            $id = Tenant::id();
            $id === null
                ? $q->whereRaw('1 = 0')
                : $q->where($q->getModel()->qualifyColumn('firm_id'), $id);
        });
        static::creating(function ($model) {
            $model->firm_id = Tenant::id() ?? throw new LogicException('No firm is set for '.static::class);
        });
    }

    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class);
    }
}
