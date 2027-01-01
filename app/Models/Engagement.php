<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Engagement extends Model
{
    use BelongsToFirm;

    protected $fillable = ['client_id', 'service_line_id', 'partner_id', 'manager_id', 'code', 'name', 'period_end', 'due_on', 'fee', 'stage'];

    protected $casts = ['period_end' => DateOnly::class, 'due_on' => DateOnly::class, 'fee' => 'float'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function serviceLine(): BelongsTo
    {
        return $this->belongsTo(ServiceLine::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function phases(): HasMany
    {
        return $this->hasMany(Phase::class)->orderBy('position');
    }

    public function team(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->orderBy('name');
    }

    /** Partners see every engagement. Everyone else sees the ones they run or work on. */
    public function scopeVisibleTo(Builder $q, User $user): void
    {
        if (! $user->isPartner()) {
            $q->where(fn ($w) => $w
                ->when($user->isManager(), fn ($m) => $m->where('manager_id', $user->id))
                ->orWhereHas('team', fn ($t) => $t->whereKey($user->id)));
        }
    }

    /** The engagements whose money this person may see. */
    public function scopeRunBy(Builder $q, User $user): void
    {
        if (! $user->isPartner()) {
            $user->isManager() ? $q->where('manager_id', $user->id) : $q->whereRaw('1 = 0');
        }
    }
}
