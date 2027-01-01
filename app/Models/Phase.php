<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Phase extends Model
{
    use BelongsToFirm;

    protected $fillable = ['engagement_id', 'name', 'position', 'budget_hours', 'progress'];

    protected $casts = ['budget_hours' => 'float', 'progress' => 'integer'];

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(Engagement::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }
}
