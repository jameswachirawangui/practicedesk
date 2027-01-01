<?php

namespace App\Support;

use App\Models\Engagement;
use App\Models\TimeEntry;
use Illuminate\Support\Collection;

/**
 * Where an engagement stands and where it will end up.
 *
 * Forecast hours for a phase = hours used / share of the work done. A phase
 * that is half done after 60 hours is heading for 120, whatever its budget says.
 * All recorded time counts, approved or not, so that warnings come early.
 */
class Performance
{
    public float $budget = 0;
    public float $used = 0;
    public float $forecast = 0;
    public float $value = 0;
    public float $cost = 0;
    public float $forecastValue = 0;
    public float $forecastCost = 0;
    public ?float $recovery = null;
    public ?float $margin = null;
    public string $health = 'on_track';
    public string $reason = '';
    /** @var array<int, array{used:float,forecast:float,known:bool}> */
    public array $phases = [];

    public const LABELS = ['over' => 'Overrun', 'watch' => 'Watch', 'on_track' => 'On track', 'complete' => 'Complete'];

    /** @param Collection<int, Engagement> $engagements with phases and team.grade loaded @return array<int, self> */
    public static function forAll(Collection $engagements): array
    {
        $totals = TimeEntry::query()
            ->whereIn('phase_id', $engagements->flatMap(fn ($e) => $e->phases->modelKeys()))
            ->groupBy('phase_id')
            ->selectRaw('phase_id, sum(hours) as h, sum(hours * charge_rate) as v, sum(hours * cost_rate) as c')
            ->get()->keyBy('phase_id');

        return $engagements->mapWithKeys(fn ($e) => [$e->id => new self($e, $totals)])->all();
    }

    public static function of(Engagement $e): self
    {
        $e->loadMissing('phases', 'team.grade');

        return self::forAll(collect([$e]))[$e->id];
    }

    private function __construct(Engagement $e, Collection $totals)
    {
        $anyProgress = false;
        foreach ($e->phases as $p) {
            $t = $totals->get($p->id);
            $used = (float) ($t->h ?? 0);
            $known = $p->progress >= 10 && $used > 0;
            $forecast = match (true) {
                $p->progress === 100 => $used,
                $known => $used / ($p->progress / 100),
                default => max($p->budget_hours, $used),
            };
            $this->phases[$p->id] = compact('used', 'forecast', 'known');
            $this->budget += $p->budget_hours;
            $this->used += $used;
            $this->forecast += $forecast;
            $this->value += (float) ($t->v ?? 0);
            $this->cost += (float) ($t->c ?? 0);
            $anyProgress = $anyProgress || $p->progress > 0;
        }
        // The hours still to come are valued at the mix of people used so far, or the team's average at the start.
        $rate = $this->used > 0 ? $this->value / $this->used : (float) $e->team->avg(fn ($u) => (float) $u->grade->charge_rate);
        $costRate = $this->used > 0 ? $this->cost / $this->used : (float) $e->team->avg(fn ($u) => (float) $u->grade->cost_rate);
        $left = max(0, $this->forecast - $this->used);
        $this->forecastValue = $this->value + $left * $rate;
        $this->forecastCost = $this->cost + $left * $costRate;
        if ($e->fee > 0 && $this->forecastValue > 0) {
            $this->recovery = $e->fee / $this->forecastValue;
            $this->margin = ($e->fee - $this->forecastCost) / $e->fee;
        }

        $over = $this->forecast - $this->budget;
        [$this->health, $this->reason] = match (true) {
            $e->stage === 'complete' => ['complete', $over > 0 && $this->budget > 0 ? 'Finished '.hrs($over).' hours over budget' : 'Finished within budget'],
            $this->budget <= 0 => ['watch', 'No budget set'],
            $this->used > $this->budget => ['over', hrs($this->used - $this->budget).' hours past the budget already'],
            $over > $this->budget * 0.1 => ['over', 'Heading for '.hrs(round($over)).' hours over budget'],
            $e->due_on->isBefore(today()) => ['watch', 'Due date has passed'],
            $over > $this->budget * 0.02 => ['watch', 'Heading for '.hrs(round($over)).' hours over budget'],
            ! $anyProgress && $this->used >= $this->budget / 2 => ['watch', 'Half the budget is used and no progress is recorded'],
            default => ['on_track', 'Within budget'],
        };
    }
}
