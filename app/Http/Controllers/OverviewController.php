<?php

namespace App\Http\Controllers;

use App\Models\Engagement;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Models\User;
use App\Support\Performance;
use App\Support\Week;
use Illuminate\Http\Request;

class OverviewController extends Controller
{
    public function __invoke(Request $request)
    {
        $me = $request->user();
        $week = Week::current();
        $engagements = Engagement::visibleTo($me)->where('stage', '!=', 'complete')
            ->with('client', 'manager', 'phases', 'team.grade')->orderBy('due_on')->get();
        $perf = Performance::forAll($engagements);
        $order = ['over' => 0, 'watch' => 1, 'on_track' => 2];
        $engagements = $engagements->sortBy(fn ($e) => [$order[$perf[$e->id]->health], $e->due_on->timestamp])->values();

        $sheet = Timesheet::with('entries')->where('user_id', $me->id)->whereDate('week_start', $week->start)->first();
        $returned = Timesheet::where('user_id', $me->id)->where('status', 'returned')->orderBy('week_start')->first();

        $awaiting = $late = null;
        if ($me->leads()) {
            $awaiting = Timesheet::reviewableBy($me)->where('status', 'submitted')->count();
            $late = Timesheet::missingFor($me, $week->previous());
        }

        return view('overview', compact('me', 'week', 'engagements', 'perf', 'sheet', 'returned', 'awaiting', 'late') + [
            'mine' => TimeEntry::where('user_id', $me->id)->whereNotNull('phase_id')
                ->whereDate('worked_on', '>=', $week->start)->sum('hours'),
        ]);
    }
}
