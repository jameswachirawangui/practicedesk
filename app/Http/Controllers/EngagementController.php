<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Engagement;
use App\Models\ServiceLine;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\Performance;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EngagementController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'stage' => ['nullable', Rule::in([...array_keys(config('practicedesk.stages')), 'open'])]]);
        $stage = $f['stage'] ?? 'open';
        $engagements = Engagement::visibleTo($request->user())
            ->when($stage === 'open', fn ($q) => $q->where('stage', '!=', 'complete'), fn ($q) => $q->where('stage', $stage))
            ->when($f['q'] ?? null, function ($q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->whereLike('name', $like)->orWhereLike('code', $like)->orWhereHas('client', fn ($c) => $c->whereLike('name', $like)));
            })
            ->with('client', 'manager', 'phases', 'team.grade')->orderBy('due_on')->paginate(25)->withQueryString();

        return view('engagements.index', ['engagements' => $engagements, 'perf' => Performance::forAll($engagements->getCollection()), 'stage' => $stage, 'q' => $f['q'] ?? '']);
    }

    public function show(Request $request, Engagement $engagement)
    {
        $engagement->load('client', 'serviceLine', 'partner', 'manager', 'phases', 'team.grade');
        $people = TimeEntry::whereIn('phase_id', $engagement->phases->modelKeys())->with('user.grade')
            ->selectRaw('user_id, sum(hours) as hours, max(worked_on) as last_day')->groupBy('user_id')->orderByDesc('hours')->get();

        return view('engagements.show', [
            'e' => $engagement, 'p' => Performance::of($engagement), 'people' => $people,
            'awaiting' => (float) TimeEntry::whereIn('phase_id', $engagement->phases->modelKeys())
                ->whereHas('timesheet', fn ($q) => $q->where('status', '!=', 'approved'))->sum('hours'),
        ]);
    }

    public function create(Request $request)
    {
        return $this->form(new Engagement(['stage' => 'planning', 'manager_id' => $request->user()->id, 'due_on' => today()->addMonths(2)]));
    }

    public function edit(Engagement $engagement)
    {
        return $this->form($engagement->load('phases', 'team'));
    }

    public function store(Request $request)
    {
        $engagement = DB::transaction(function () use ($request) {
            $data = $this->validated($request);
            $e = Engagement::create([...collect($data)->except('team', 'phases')->all(), 'code' => $this->nextCode($data['client_id'])]);
            $this->savePlan($e, $data);
            record_activity("Created {$e->code}, {$e->name}, with ".hrs(collect($data['phases'])->sum('budget_hours')).' budget hours and a fee of '.money($e->fee));

            return $e;
        });

        return redirect()->route('engagements.show', $engagement)->with('status', 'Engagement created.');
    }

    public function update(Request $request, Engagement $engagement)
    {
        DB::transaction(function () use ($request, $engagement) {
            $data = $this->validated($request, $engagement);
            [$hours, $fee, $stage] = [(float) $engagement->phases()->sum('budget_hours'), $engagement->fee, $engagement->stage];
            $engagement->update(collect($data)->except('team', 'phases')->all());
            $this->savePlan($engagement, $data);

            $now = (float) $engagement->phases()->sum('budget_hours');
            $changes = array_filter([
                $hours !== $now ? 'budget from '.hrs($hours).' to '.hrs($now).' hours' : null,
                $fee !== (float) $data['fee'] ? 'fee from '.money($fee).' to '.money($data['fee']) : null,
                $stage !== $data['stage'] ? 'stage to '.config('practicedesk.stages')[$data['stage']] : null,
            ]);
            record_activity("Updated {$engagement->code}".($changes ? ': '.implode(', ', $changes) : ''));
        });

        return redirect()->route('engagements.show', $engagement)->with('status', 'Changes saved.');
    }

    public function progress(Request $request, Engagement $engagement)
    {
        $data = $request->validate(['progress' => 'required|array', 'progress.*' => 'required|integer|min:0|max:100', 'stage' => ['required', Rule::in(array_keys(config('practicedesk.stages')))]]);
        DB::transaction(function () use ($engagement, $data) {
            foreach ($engagement->phases as $phase) {
                if (isset($data['progress'][$phase->id])) {
                    $phase->update(['progress' => $data['progress'][$phase->id]]);
                }
            }
            $engagement->update(['stage' => $data['stage']]);
            record_activity("Updated progress on {$engagement->code}");
        });

        return back()->with('status', 'Progress saved.');
    }

    private function form(Engagement $e)
    {
        $people = User::inFirm()->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $e->exists ? [...$e->team->modelKeys(), $e->partner_id, $e->manager_id] : []))->orderBy('name')->get();

        return view('engagements.form', [
            'e' => $e, 'people' => $people,
            'clients' => Client::where(fn ($q) => $q->where('active', true)->orWhere('id', $e->client_id))->orderBy('name')->get(),
            'services' => ServiceLine::orderBy('name')->get(),
        ]);
    }

    private function validated(Request $request, ?Engagement $e = null): array
    {
        $ours = fn (string $table) => Rule::exists($table, 'id')->where('firm_id', Tenant::id());
        $data = $request->validate([
            'client_id' => ['required', $ours('clients')],
            'service_line_id' => ['required', $ours('service_lines')],
            'name' => 'required|string|max:160',
            'partner_id' => ['required', $ours('users')->where('role', 'partner')],
            'manager_id' => ['required', $ours('users')->whereIn('role', ['partner', 'manager'])],
            'period_end' => 'nullable|date',
            'due_on' => 'required|date',
            'fee' => 'required|numeric|min:0|max:99999999999',
            'stage' => ['required', Rule::in(array_keys(config('practicedesk.stages')))],
            'team' => 'required|array|min:1',
            'team.*' => ['integer', 'distinct', $ours('users')],
            'phases' => 'required|array|min:1|max:30',
            'phases.*.id' => 'nullable|integer',
            'phases.*.name' => 'required|string|max:80',
            'phases.*.budget_hours' => 'required|numeric|min:0|max:99999',
        ], ['team.required' => 'Choose at least one person for the team.', 'phases.required' => 'Add at least one phase.', 'phases.*.name.required' => 'Give every phase a name.', 'phases.*.budget_hours.required' => 'Give every phase its hours. Use 0 if there are none.']);
        // A manager can only create or keep engagements under their own name.
        if (! $request->user()->isPartner() && (int) $data['manager_id'] !== $request->user()->id) {
            throw ValidationException::withMessages(['manager_id' => 'Only a partner can give an engagement to another manager.']);
        }

        return $data;
    }

    private function savePlan(Engagement $e, array $data): void
    {
        $e->team()->sync($data['team']);
        $keep = [];
        foreach (array_values($data['phases']) as $i => $row) {
            $values = ['name' => $row['name'], 'budget_hours' => $row['budget_hours'], 'position' => $i];
            // Looked up through the engagement, so a phase from elsewhere can't be named here.
            $phase = empty($row['id']) ? null : $e->phases()->find($row['id']);
            $phase ? $phase->update($values) : $phase = $e->phases()->create($values);
            $keep[] = $phase->id;
        }
        foreach ($e->phases()->whereNotIn('id', $keep)->withCount('entries')->get() as $gone) {
            if ($gone->entries_count) {
                throw ValidationException::withMessages(['phases' => "“{$gone->name}” has time recorded on it, so it can't be removed."]);
            }
            $gone->delete();
        }
    }

    private function nextCode(int $clientId): string
    {
        $client = Client::lockForUpdate()->findOrFail($clientId);
        $base = $client->code.'-'.now()->format('y').'-';
        $last = Engagement::where('code', 'like', addcslashes($base, '%_\\').'%')->pluck('code')->map(fn ($c) => (int) substr($c, strlen($base)))->max() ?? 0;

        return $base.str_pad((string) ($last + 1), 2, '0', STR_PAD_LEFT);
    }
}
