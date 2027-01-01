@php($wk = fn ($s) => \App\Support\Week::of($s->week_start->format('Y-m-d'))->label())
<x-layout title="Approvals">
<div class="head"><div><h1>{{ $waiting->isEmpty() ? 'Nothing is waiting for approval' : ($waiting->count() === 1 ? 'One timesheet to approve' : $waiting->count().' timesheets to approve') }}</h1></div></div>
<div class="stack">
@if ($waiting->isNotEmpty())<section><table class="cards"><thead><tr><th>Person</th><th>Week</th><th class="num">Hours</th><th class="num">Client hours</th><th></th></tr></thead><tbody>
@foreach ($waiting as $s)<tr><td><a class="main" href="{{ route('approvals.show', $s) }}">{{ $s->user->name }}</a><span class="sub">{{ $s->user->grade->name }}</span></td><td data-l="Week">{{ $wk($s) }}</td><td class="num" data-l="Hours">{{ hrs($s->entries->sum('hours')) }} of {{ hrs($s->user->weekly_hours) }}</td><td class="num" data-l="Client hours">{{ hrs($s->entries->whereNotNull('phase_id')->sum('hours')) }}</td><td class="num wide"><a href="{{ route('approvals.show', $s) }}">Review</a></td></tr>@endforeach
</tbody></table></section>@endif
<section id="late"><h2>Missing for {{ $last->label() }}</h2>@if ($late->isEmpty())<p class="muted">Everyone has submitted.</p>@else<ul class="do">@foreach ($late as $u)<li><span>{{ $u->name }}</span><a href="mailto:{{ $u->email }}?subject={{ rawurlencode('Your time for '.$last->label()) }}">Email a reminder</a></li>@endforeach</ul>@endif</section>
@if ($recent->isNotEmpty())<section><h2>Reviewed recently</h2><table class="cards"><thead><tr><th>Person</th><th>Week</th><th class="num">Hours</th><th>Decision</th><th>By</th></tr></thead><tbody>
@foreach ($recent as $s)<tr><td><a class="main" href="{{ route('approvals.show', $s) }}">{{ $s->user->name }}</a></td><td data-l="Week">{{ $wk($s) }}</td><td class="num" data-l="Hours">{{ hrs($s->entries->sum('hours')) }}</td><td data-l="Decision"><span><span class="tag {{ $s->status }}">{{ \App\Models\Timesheet::LABELS[$s->status] }}</span></span></td><td data-l="By">{{ $s->reviewed_by === $s->user_id ? 'Self-certified' : $s->reviewer?->name }}</td></tr>@endforeach
</tbody></table></section>@endif
</div></x-layout>
