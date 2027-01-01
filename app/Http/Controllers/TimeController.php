<?php

namespace App\Http\Controllers;

use App\Ai\AiUnavailable;
use App\Ai\TimesheetDrafter;
use App\Models\Phase;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Models\User;
use App\Support\Week;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TimeController extends Controller
{
    public function show(Request $request)
    {
        $me = $request->user();
        $week = Week::of($request->query('week'));
        $sheet = Timesheet::with('entries.phase.engagement.client', 'reviewer')
            ->where('user_id', $me->id)->whereDate('week_start', $week->start)->first() ?? new Timesheet;
        $phases = $this->phasesFor($me);
        $lines = self::lines($sheet->entries ?? collect());

        // A quick start: the same lines as last week, with no hours.
        $suggested = collect();
        if ($lines->isEmpty() && $sheet->editable()) {
            $last = Timesheet::with('entries.phase.engagement.client')->where('user_id', $me->id)
                ->whereDate('week_start', '<', $week->start)->orderByDesc('week_start')->first();
            $open = $phases->modelKeys();
            $suggested = self::lines($last?->entries ?? collect())
                ->filter(fn ($l) => $l['phase_id'] ? in_array($l['phase_id'], $open, true) : $l['internal'] !== 'leave')
                ->map(fn ($l) => [...$l, 'hours' => [], 'note' => ''])->values();
        }

        return view('time', compact('me', 'week', 'sheet', 'lines', 'suggested', 'phases'));
    }

    public function save(Request $request)
    {
        $me = $request->user();
        $week = $this->week($request);
        $allowed = $this->phasesFor($me)->modelKeys();
        $data = $request->validate([
            'lines' => 'present|array|max:60',
            'lines.*.phase_id' => ['nullable', 'integer'],
            'lines.*.internal' => ['nullable', Rule::in(array_keys(config('practicedesk.internal')))],
            'lines.*.note' => 'nullable|string|max:300',
            'lines.*.hours' => 'required|array|size:7',
            'lines.*.hours.*' => 'nullable|numeric|min:0|max:24|multiple_of:0.25',
        ], [
            'lines.*.hours.*.*' => 'Enter hours from 0 to 24, in quarters of an hour, such as 1.25.',
        ]);

        $sheet = DB::transaction(function () use ($me, $week, $data, $allowed) {
            $sheet = Timesheet::firstOrCreate(['user_id' => $me->id, 'week_start' => $week->key()]);
            $sheet = Timesheet::lockForUpdate()->findOrFail($sheet->id);
            $this->mustBeEditable($sheet);
            // Time already on this sheet stays valid if the person has since left the team.
            $allowed = array_merge($allowed, $sheet->entries()->whereNotNull('phase_id')->pluck('phase_id')->all());

            $totals = array_fill(0, 7, 0.0);
            $seen = $rows = [];
            foreach ($data['lines'] as $line) {
                $phase = $line['phase_id'] ?? null;
                $internal = $line['internal'] ?? null;
                if (($phase === null) === ($internal === null)) {
                    throw ValidationException::withMessages(['lines' => 'Choose the work for every line.']);
                }
                if ($phase !== null && ! in_array((int) $phase, $allowed, true)) {
                    throw ValidationException::withMessages(['lines' => 'One of these phases is closed or not assigned to you. Reload the page and try again.']);
                }
                if (isset($seen[$key = $phase.'|'.$internal])) {
                    throw ValidationException::withMessages(['lines' => 'The same work is listed twice. Put its hours on one line.']);
                }
                $seen[$key] = true;
                foreach (array_values($line['hours']) as $i => $hours) {
                    if ((float) $hours > 0) {
                        $totals[$i] += (float) $hours;
                        $rows[] = [
                            'user_id' => $me->id, 'phase_id' => $phase, 'internal' => $internal,
                            'worked_on' => $week->days()[$i]->format('Y-m-d'), 'hours' => $hours, 'note' => $line['note'] ?? null,
                            'charge_rate' => $me->grade->charge_rate, 'cost_rate' => $me->grade->cost_rate,
                        ];
                    }
                }
            }
            if (max($totals) > 24) {
                throw ValidationException::withMessages(['lines' => 'One day adds up to more than 24 hours.']);
            }
            $sheet->entries()->delete();
            $sheet->entries()->createMany($rows);

            return $sheet;
        });

        return response()->json(['saved' => true, 'total' => (float) $sheet->entries()->sum('hours')]);
    }

    /** Suggest lines from a plain description. Saves nothing. */
    public function draft(Request $request, TimesheetDrafter $drafter)
    {
        $week = $this->week($request);
        $text = $request->validate(['text' => 'required|string|min:5|max:2000'], ['text.*' => 'Describe your week in up to 2,000 letters.'])['text'];
        $me = $request->user();
        $sheet = Timesheet::where('user_id', $me->id)->whereDate('week_start', $week->start)->first();
        if ($sheet) {
            $this->mustBeEditable($sheet);
        }
        try {
            return response()->json($drafter->draft($me->firm, $me, $week, $text, $this->phasesFor($me)));
        } catch (AiUnavailable $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }
    }

    public function submit(Request $request)
    {
        $me = $request->user();
        $week = $this->week($request);
        $message = DB::transaction(function () use ($me, $week) {
            $sheet = Timesheet::where('user_id', $me->id)->whereDate('week_start', $week->start)->lockForUpdate()->first();
            if (! $sheet || $sheet->entries()->doesntExist()) {
                throw ValidationException::withMessages(['lines' => 'Add some hours before you submit the week.']);
            }
            $this->mustBeEditable($sheet);
            // Partners answer for their own time. Everyone else needs a second person.
            $own = $me->isPartner();
            $sheet->update([
                'status' => $own ? 'approved' : 'submitted', 'submitted_at' => now(),
                'reviewed_by' => $own ? $me->id : null, 'reviewed_at' => $own ? now() : null, 'review_note' => null,
            ]);
            record_activity(($own ? 'Submitted and self-certified' : 'Submitted').' time for '.$week->label());

            return $own ? 'Your time is recorded.' : 'Submitted for approval.';
        });

        return redirect()->route('time', ['week' => $week->key()])->with('status', $message);
    }

    /** @return Collection<int, array> one line per piece of work, with hours by date */
    public static function lines(Collection $entries): Collection
    {
        return $entries->groupBy(fn ($e) => $e->phase_id.'|'.$e->internal)->map(fn ($g) => [
            'phase_id' => $g[0]->phase_id,
            'internal' => $g[0]->internal,
            'title' => $g[0]->phase ? $g[0]->phase->engagement->client->name : config('practicedesk.internal')[$g[0]->internal],
            'detail' => $g[0]->phase ? $g[0]->phase->engagement->name.', '.$g[0]->phase->name : 'Not client work',
            'note' => (string) $g[0]->note,
            'hours' => $g->pluck('hours', fn ($e) => $e->worked_on->format('Y-m-d'))->all(),
        ])->sortBy(fn ($l) => [$l['phase_id'] === null, $l['title'], $l['detail']])->values();
    }

    private function phasesFor(User $me): \Illuminate\Database\Eloquent\Collection
    {
        return Phase::with('engagement.client')
            ->whereHas('engagement', fn ($q) => $q->visibleTo($me)->where('stage', '!=', 'complete'))
            ->orderBy('engagement_id')->orderBy('position')->get();
    }

    private function week(Request $request): Week
    {
        $request->validate(['week' => 'required|date_format:Y-m-d']);
        $week = Week::of($request->input('week'));
        if ($week->start->isAfter(today()->addMonths(3)) || $week->start->isBefore(today()->subYear())) {
            throw ValidationException::withMessages(['week' => 'Choose a week from the past year or the next three months.']);
        }

        return $week;
    }

    private function mustBeEditable(Timesheet $sheet): void
    {
        if (! $sheet->editable()) {
            throw ValidationException::withMessages(['lines' => 'This week has been submitted, so it can no longer be changed.']);
        }
    }
}
