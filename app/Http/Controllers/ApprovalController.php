<?php

namespace App\Http\Controllers;

use App\Models\Timesheet;
use App\Support\Week;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApprovalController extends Controller
{
    public function index(Request $request)
    {
        $me = $request->user();
        $base = fn () => Timesheet::reviewableBy($me)->with('user.grade', 'entries');
        $last = Week::current()->previous();

        return view('approvals', [
            'waiting' => $base()->where('status', 'submitted')->orderBy('week_start')->get(),
            'recent' => $base()->with('reviewer')->whereIn('status', ['approved', 'returned'])->orderByDesc('reviewed_at')->limit(12)->get(),
            'late' => Timesheet::missingFor($me, $last)->where('id', '!=', $me->id),
            'last' => $last,
        ]);
    }

    public function show(Request $request, Timesheet $timesheet)
    {
        $this->mustReview($request, $timesheet);
        $timesheet->load('user.grade', 'reviewer', 'entries.phase.engagement.client');

        return view('approval', [
            'sheet' => $timesheet,
            'week' => Week::of($timesheet->week_start->format('Y-m-d')),
            'lines' => TimeController::lines($timesheet->entries),
        ]);
    }

    public function decide(Request $request, Timesheet $timesheet)
    {
        $this->mustReview($request, $timesheet);
        $data = $request->validate([
            'decision' => 'required|in:approved,returned',
            'review_note' => 'required_if:decision,returned|nullable|string|max:500',
        ], ['review_note.required_if' => 'Say what needs to change, so they can fix it.']);

        DB::transaction(function () use ($request, $timesheet, $data) {
            $sheet = Timesheet::lockForUpdate()->findOrFail($timesheet->id);
            // A partner may also reopen a week that was already approved.
            $reopening = $sheet->status === 'approved' && $data['decision'] === 'returned' && $request->user()->isPartner();
            if ($sheet->status !== 'submitted' && ! $reopening) {
                throw ValidationException::withMessages(['decision' => 'This week has already been reviewed.']);
            }
            $sheet->update(['status' => $data['decision'], 'review_note' => $data['review_note'] ?? null, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
            record_activity(($reopening ? 'Reopened ' : ucfirst($data['decision']).' ').$sheet->user->name.'’s time for '.Week::of($sheet->week_start->format('Y-m-d'))->label());
        });

        return redirect()->route('approvals')->with('status', $data['decision'] === 'approved' ? 'Time approved.' : 'Sent back with your note.');
    }

    private function mustReview(Request $request, Timesheet $timesheet): void
    {
        abort_unless(Timesheet::reviewableBy($request->user())->whereKey($timesheet->id)->exists(), 403);
    }
}
