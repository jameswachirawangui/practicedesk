@php($run = auth()->user()->can('run', $e))
<x-layout :title="$e->client->name">
<div class="head"><div><h1>{{ $e->client->name }}</h1><p>{{ $e->name }}, {{ $e->code }}</p></div>@if ($run)<a class="btn plain" href="{{ route('engagements.edit', $e) }}">Edit engagement</a>@endif</div>
<div class="stack">
<div class="big"><div><span class="tag {{ $p->health }}">{{ \App\Support\Performance::LABELS[$p->health] }}</span><p class="say" style="margin-top:9px">{{ $p->reason }}</p><x-rail :used="$p->used" :forecast="$p->forecast" :budget="$p->budget" :health="$p->health" /><x-key /></div>
<dl><div><dt>Budget</dt><dd>{{ hrs($p->budget) }} hours</dd></div><div><dt>Used</dt><dd>{{ hrs($p->used) }} hours</dd></div>@if ($awaiting > 0)<div><dt>Of which not yet approved</dt><dd>{{ hrs($awaiting) }} hours</dd></div>@endif<div><dt>Forecast to finish</dt><dd>{{ hrs(round($p->forecast)) }} hours</dd></div>
@if ($run)<div><dt>Fee</dt><dd>{{ money($e->fee) }}</dd></div><div><dt>Forecast recovery</dt><dd>{{ percent($p->recovery) }}</dd></div>@can('partner')<div><dt>Forecast margin</dt><dd>{{ percent($p->margin) }}</dd></div>@endcan @endif</dl></div>
@if ($run)<p class="small muted" style="margin-top:-20px">Recovery is the fee divided by the forecast hours at charge-out rates. Below 100%, the work costs more at your rates than the client is paying.</p>@endif
<section><h2>Phases</h2>
@if ($run)<form method="post" action="{{ route('engagements.progress', $e) }}">@csrf @endif
<table class="cards"><thead><tr><th>Phase</th><th style="width:36%">Hours against budget</th><th style="width:26%">Work done</th></tr></thead><tbody>
@foreach ($e->phases as $ph)
@php($x = $p->phases[$ph->id])
@php($state = $x['used'] > $ph->budget_hours || $x['forecast'] > $ph->budget_hours * 1.1 ? 'over' : 'on_track')
<tr><td><strong>{{ $ph->name }}</strong></td><td class="wide"><x-rail :used="$x['used']" :forecast="$x['forecast']" :budget="$ph->budget_hours" :health="$state" /><span class="small">{{ hrs($x['used']) }} of {{ hrs($ph->budget_hours) }} hours{{ $x['known'] && $ph->progress < 100 ? ', heading for '.hrs(round($x['forecast'], 1)) : '' }}</span></td>
<td class="wide">@if ($run)<div class="prog"><input type="range" name="progress[{{ $ph->id }}]" min="0" max="100" step="5" value="{{ $ph->progress }}" aria-label="Work done on {{ $ph->name }}, percent"><output>{{ $ph->progress }}%</output></div>@else{{ $ph->progress }}% done @endif</td></tr>
@endforeach</tbody></table>
@if ($run)<div class="row" style="margin-top:16px"><label for="stage" style="margin:0">Stage</label><select id="stage" name="stage" style="width:auto">@foreach (config('practicedesk.stages') as $k => $n)<option value="{{ $k }}" @selected($e->stage === $k)>{{ $n }}</option>@endforeach</select><button class="btn">Save progress</button></div><p class="hint">Judge how much of the work is done, not how many hours are used. The forecast comes from this. Completing an engagement stops new time on it.</p></form>@endif</section>
<section><h2>People</h2><table class="cards"><thead><tr><th>Name</th><th>Grade</th><th class="num">Hours so far</th><th class="num">Last worked</th></tr></thead><tbody>
@foreach ($e->team as $u)@php($t = $people->firstWhere('user_id', $u->id))<tr><td><strong>{{ $u->name }}</strong></td><td data-l="Grade">{{ $u->grade->name }}</td><td class="num" data-l="Hours so far">{{ hrs($t->hours ?? 0) }}</td><td class="num" data-l="Last worked">{{ $t ? \Carbon\Carbon::parse($t->last_day)->format('j M Y') : 'Not yet' }}</td></tr>@endforeach
@foreach ($people->whereNotIn('user_id', $e->team->modelKeys()) as $t)<tr><td><strong>{{ $t->user->name }}</strong><span class="sub">No longer on the team</span></td><td data-l="Grade">{{ $t->user->grade->name }}</td><td class="num" data-l="Hours so far">{{ hrs($t->hours) }}</td><td class="num" data-l="Last worked">{{ \Carbon\Carbon::parse($t->last_day)->format('j M Y') }}</td></tr>@endforeach
</tbody></table></section>
<section><h2>Details</h2><dl style="max-width:560px"><div><dt>Service</dt><dd>{{ $e->serviceLine->name }}</dd></div><div><dt>Partner</dt><dd>{{ $e->partner->name }}</dd></div><div><dt>Manager</dt><dd>{{ $e->manager->name }}</dd></div>@if ($e->period_end)<div><dt>Period end</dt><dd>{{ $e->period_end->format('j M Y') }}</dd></div>@endif<div><dt>Due</dt><dd>{{ $e->due_on->format('j M Y') }}</dd></div><div><dt>Stage</dt><dd>{{ config('practicedesk.stages')[$e->stage] }}</dd></div></dl></section>
</div></x-layout>
