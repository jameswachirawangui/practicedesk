<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimeEntry extends Model
{
    use BelongsToFirm;

    protected $fillable = ['timesheet_id', 'user_id', 'phase_id', 'internal', 'worked_on', 'hours', 'note', 'charge_rate', 'cost_rate'];

    protected $casts = ['worked_on' => DateOnly::class, 'hours' => 'float'];

    public function phase(): BelongsTo
    {
        return $this->belongsTo(Phase::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function timesheet(): BelongsTo
    {
        return $this->belongsTo(Timesheet::class);
    }
}
