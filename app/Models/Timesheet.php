<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Timesheet extends Model
{
    use BelongsToFirm;

    protected $fillable = ['user_id', 'week_start', 'status', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected $casts = ['week_start' => DateOnly::class, 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];

    protected $attributes = ['status' => 'draft'];

    public const LABELS = ['draft' => 'Draft', 'submitted' => 'Awaiting approval', 'approved' => 'Approved', 'returned' => 'Returned'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function editable(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true);
    }

    /** People this person is responsible for who have not submitted their time for a week. */
    public static function missingFor(User $lead, \App\Support\Week $week): \Illuminate\Support\Collection
    {
        $done = static::whereDate('week_start', $week->start)->whereIn('status', ['submitted', 'approved'])->pluck('user_id');

        return User::inFirm()->where('active', true)->whereNotIn('id', $done)
            // People who joined after that week ended owe nothing for it.
            ->where('created_at', '<', $week->next()->start)
            ->when(! $lead->isPartner(), fn ($q) => $q->where('manager_id', $lead->id))
            ->orderBy('name')->get();
    }

    /** Sheets this person may review: a partner everyone else's, a manager their own team's. */
    public function scopeReviewableBy(Builder $q, User $user): void
    {
        $q->where('user_id', '!=', $user->id);
        if (! $user->isPartner()) {
            $user->isManager()
                ? $q->whereHas('user', fn ($u) => $u->where('manager_id', $user->id))
                : $q->whereRaw('1 = 0');
        }
    }
}
