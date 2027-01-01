<?php

namespace App\Http\Controllers;

use App\Ai\TimesheetDrafter;
use App\Models\Activity;
use App\Models\AiDraft;
use App\Models\Grade;
use App\Models\ServiceLine;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    public function show()
    {
        return view('settings', ['firm' => Tenant::firm(), 'drafts' => AiDraft::thisMonth(), 'grades' => Grade::orderByDesc('charge_rate')->get(), 'services' => ServiceLine::orderBy('name')->get()]);
    }

    public function brand(Request $request)
    {
        $firm = Tenant::firm();
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // No SVG: it can carry scripts.
            'logo' => 'nullable|image|mimes:png,jpg,jpeg|max:1024|dimensions:max_width=3000,max_height=3000',
        ], ['logo.mimes' => 'Use a PNG or JPG file.', 'logo.max' => 'Use a file smaller than 1 MB.']);
        $old = $firm->logo_path;
        if ($request->hasFile('logo')) {
            $firm->logo_path = $request->file('logo')->store('logos');
        } elseif ($request->boolean('remove_logo')) {
            $firm->logo_path = null;
        }
        $firm->fill(['name' => $data['name'], 'color' => strtoupper($data['color'])])->save();
        if ($old && $old !== $firm->logo_path) {
            Storage::delete($old);
        }
        record_activity('Updated the firm’s brand');

        return back()->with('status', 'Brand saved.');
    }

    public function grades(Request $request)
    {
        $rows = $request->validate([
            'grades' => 'required|array|min:1|max:20', 'grades.*.id' => 'nullable|integer', 'grades.*.name' => 'required|string|max:60|distinct:ignore_case',
            'grades.*.charge_rate' => 'required|numeric|min:0|max:9999999', 'grades.*.cost_rate' => 'required|numeric|min:0|max:9999999',
        ], ['grades.*.name.distinct' => 'Two grades have the same name.'])['grades'];
        DB::transaction(function () use ($rows) {
            $keep = [];
            foreach ($rows as $r) {
                $g = empty($r['id']) ? null : Grade::find($r['id']);
                $values = collect($r)->except('id')->all();
                $g ? $g->update($values) : $g = Grade::create($values);
                $keep[] = $g->id;
            }
            $gone = Grade::whereNotIn('id', $keep)->get();
            if (User::inFirm()->whereIn('grade_id', $gone->modelKeys())->exists()) {
                throw ValidationException::withMessages(['grades' => 'Someone still has a grade you removed. Move them to another grade first.']);
            }
            Grade::whereKey($gone->modelKeys())->delete();
            record_activity('Updated grades and hourly rates');
        });

        return back()->with('status', 'Grades saved. New rates apply to time recorded from now on.');
    }

    public function services(Request $request)
    {
        $rows = $request->validate([
            'services' => 'required|array|min:1|max:30', 'services.*.id' => 'nullable|integer', 'services.*.name' => 'required|string|max:80|distinct:ignore_case',
            'services.*.phases' => 'required|string|max:2000',
        ], ['services.*.phases.required' => 'Give every service at least one phase.', 'services.*.name.distinct' => 'Two services have the same name.'])['services'];
        DB::transaction(function () use ($rows) {
            foreach ($rows as $r) {
                $phases = [];
                foreach (preg_split('/\R/', trim($r['phases'])) as $line) {
                    if (trim($line) === '') {
                        continue;
                    }
                    if (! preg_match('/^(.{1,80}?)[\s:,-]+(\d{1,3})\s*%?$/u', trim($line), $m)) {
                        throw ValidationException::withMessages(['services' => "Write each phase as a name and a percentage, such as “Planning 15”. Check “{$line}” in {$r['name']}."]);
                    }
                    $phases[] = ['name' => $m[1], 'share' => (int) $m[2]];
                }
                if (array_sum(array_column($phases, 'share')) !== 100) {
                    throw ValidationException::withMessages(['services' => "The phases of {$r['name']} add up to ".array_sum(array_column($phases, 'share')).'%. They must add up to 100%.']);
                }
                $s = empty($r['id']) ? null : ServiceLine::find($r['id']);
                $s ? $s->update(['name' => $r['name'], 'phases' => $phases]) : ServiceLine::create(['name' => $r['name'], 'phases' => $phases]);
            }
            record_activity('Updated services and their phases');
        });

        return back()->with('status', 'Services saved. Existing engagements keep their own phases.');
    }

    public function ai(Request $request)
    {
        // Anyone can sign in to a demo site, so no one's key belongs there.
        abort_if(config('practicedesk.demo'), 403);
        $firm = Tenant::firm();
        $data = $request->validate([
            'ai_key' => ['nullable', 'string', 'max:300', 'regex:/^sk-[A-Za-z0-9_-]{20,}$/'],
            'ai_monthly_limit' => 'required|integer|min:1|max:100000',
        ], ['ai_key.regex' => 'That does not look like an OpenAI key. It starts with “sk-”.']);
        $on = $request->boolean('ai_enabled');
        $message = 'AI settings saved.';

        if ($request->boolean('remove_key')) {
            $firm->ai_key = null;
            $on = false;
        } elseif (filled($data['ai_key'] ?? null)) {
            $works = TimesheetDrafter::keyWorks($data['ai_key']);
            if ($works === false) {
                throw ValidationException::withMessages(['ai_key' => 'OpenAI did not accept this key. Copy it again from your OpenAI account.']);
            }
            $firm->ai_key = $data['ai_key'];
            $message = $works ? 'AI settings saved. OpenAI accepted the key.' : 'AI settings saved, but the key could not be checked now. Try a draft to make sure it works.';
        }
        if ($on && ! $firm->aiKey()) {
            throw ValidationException::withMessages(['ai_key' => 'Add your firm’s OpenAI key before you turn AI on.']);
        }
        $firm->forceFill(['ai_enabled' => $on, 'ai_hide_clients' => $request->boolean('ai_hide_clients'), 'ai_monthly_limit' => $data['ai_monthly_limit']]);
        $changes = array_filter([
            $firm->isDirty('ai_enabled') ? ($on ? 'turned on' : 'turned off') : null,
            $request->boolean('remove_key') ? 'key removed' : (filled($data['ai_key'] ?? null) ? 'new key' : null),
            $firm->isDirty('ai_hide_clients') ? ($firm->ai_hide_clients ? 'client names hidden' : 'client names sent') : null,
            $firm->isDirty('ai_monthly_limit') ? "limit {$firm->ai_monthly_limit} a month" : null,
        ]);
        $firm->save();
        if ($changes) {
            record_activity('Changed AI settings: '.implode(', ', $changes));
        }

        return back()->with('status', $message);
    }

    public function activity()
    {
        return view('activity', ['items' => Activity::with('user')->latest('created_at')->latest('id')->paginate(50)]);
    }
}
