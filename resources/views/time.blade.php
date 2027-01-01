@php($locked = $sheet->exists && ! $sheet->editable())
@php($days = $week->days())
@php($rows = $lines->isEmpty() ? $suggested : $lines)
@php($pick = $week->key() === \App\Support\Week::current()->key() ? today()->dayOfWeekIso - 1 : 0)
<x-layout title="My time">
<div class="head"><div><h1>My time</h1><p>{{ $week->label() }} <span class="tag {{ $sheet->status }}">{{ \App\Models\Timesheet::LABELS[$sheet->status] }}</span></p></div>
<div class="week"><a class="btn plain" href="{{ route('time', ['week' => $week->previous()->key()]) }}">Previous</a><a class="btn plain" href="{{ route('time') }}">This week</a><a class="btn plain" href="{{ route('time', ['week' => $week->next()->key()]) }}">Next</a></div></div>
@if ($sheet->status === 'returned')<div class="note warn"><strong>{{ $sheet->reviewer?->name ?? 'Your reviewer' }} sent this back.</strong> {{ $sheet->review_note }}</div>@endif
@if ($lines->isEmpty() && $suggested->isNotEmpty())<p class="muted" style="margin-bottom:14px">These are last week’s lines, ready to fill in. Lines without hours aren’t saved.</p>@endif
<div id="time" data-save="{{ route('time.save') }}" data-week="{{ $week->key() }}" @if ($locked) data-locked @endif>
<div class="note bad" id="time-error" role="alert" hidden></div>
@if (! $locked && $me->firm->aiReady())
<details class="tell" @if ($lines->isEmpty()) open @endif><summary>Describe your week instead</summary>
<label for="tell">What did you work on?</label><textarea id="tell" maxlength="2000" placeholder="Monday and Tuesday stock count at Twiga. Jumatano asubuhi, training."></textarea>
<div class="row"><button class="btn" type="button" id="tell-go" data-url="{{ route('time.draft') }}">Suggest hours</button><span class="muted small" id="tell-status" role="status">Nothing is saved until you agree.</span></div>
<p class="hint">Your words go to OpenAI{{ $me->firm->ai_hide_clients ? ', with the client names we recognise replaced by codes' : '' }}. Leave out anything private.</p></details>
<div class="note offer" id="offer" role="status" tabindex="-1" hidden><strong></strong><ul></ul><div class="row"><button class="btn" type="button" id="offer-keep">Keep these hours</button><button class="btn plain" type="button" id="offer-undo">Undo</button></div></div>
@endif
<div class="days">@foreach ($days as $i => $d)<button type="button" data-day="{{ $i }}" aria-pressed="{{ $i === $pick ? 'true' : 'false' }}">{{ $d->format('D') }}<br>{{ $d->format('j') }}<small data-total="{{ $i }}">–</small></button>@endforeach</div>
<table class="sheet" data-day="{{ $pick }}"><thead><tr><th>Work</th>@foreach ($days as $d)<th class="h {{ $d->isToday() ? 'today' : '' }}">{{ $d->format('D') }}<br>{{ $d->format('j M') }}</th>@endforeach<th class="num">Total</th><th></th></tr></thead>
<tbody>@foreach ($rows as $l)<x-time-line :line="$l" :days="$days" :locked="$locked" />@endforeach</tbody>
<tfoot><tr><td>Total</td>@foreach ($days as $i => $d)<td class="h" data-total="{{ $i }}"></td>@endforeach<td class="num" data-total="all"></td><td></td></tr></tfoot></table>
<p id="empty" class="muted" hidden style="padding:18px 0">No work on this week yet.@unless ($locked) Choose what you worked on below.@endunless</p>
@unless ($locked)
<div class="adder"><label class="skip" for="add">Add work</label><select id="add"><option value="">Add work to this week</option>
@foreach ($phases->groupBy('engagement_id') as $group)<optgroup label="{{ $group[0]->engagement->client->name }}: {{ $group[0]->engagement->name }}">@foreach ($group as $ph)<option value="p{{ $ph->id }}" data-phase="{{ $ph->id }}" data-title="{{ $ph->engagement->client->name }}" data-detail="{{ $ph->engagement->name }}, {{ $ph->name }}">{{ $ph->name }}</option>@endforeach</optgroup>@endforeach
<optgroup label="Not client work">@foreach (config('practicedesk.internal') as $k => $n)<option value="i{{ $k }}" data-internal="{{ $k }}" data-title="{{ $n }}" data-detail="Not client work">{{ $n }}</option>@endforeach</optgroup></select></div>
<template id="line"><x-time-line :line="['phase_id' => null, 'internal' => null, 'title' => '', 'detail' => '', 'note' => '', 'hours' => []]" :days="$days" :locked="false" /></template>
@endunless
<div class="bar"><span><strong data-total="all">0</strong> of {{ hrs($me->weekly_hours) }} hours</span>
@if ($locked)<span class="muted">{{ $sheet->status === 'approved' ? 'Approved. Ask a partner if something is wrong.' : 'Waiting for approval.' }}</span>
@else<div class="row"><span id="saved" class="muted small" role="status">{{ $lines->isEmpty() ? '' : 'Saved' }}</span>
<form id="submit" method="post" action="{{ route('time.submit') }}">@csrf<input type="hidden" name="week" value="{{ $week->key() }}"><button class="btn">Submit week</button></form></div>@endif</div>
</div></x-layout>
