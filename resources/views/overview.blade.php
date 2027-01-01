@php($count = $engagements->filter(fn ($e) => $perf[$e->id]->health === 'over')->count())
<x-layout title="Overview">
<div class="head"><div>
  <h1>@if ($me->leads()){{ $count === 0 ? 'No engagement is heading over budget' : ($count === 1 ? 'One engagement is heading over budget' : $count.' engagements are heading over budget') }}@else Your week, {{ $week->label() }}@endif</h1>
  <p>@if ($me->leads()){{ $engagements->count() }} open {{ $engagements->count() === 1 ? 'engagement' : 'engagements' }}, most urgent first.@else You have recorded {{ hrs($sheet?->entries->sum('hours') ?? 0) }} of {{ hrs($me->weekly_hours) }} hours.@endif</p>
</div><a class="btn" href="{{ route('time') }}">Record time</a></div>
<div class="stack">
@php($todo = array_filter([
  $returned ? ['Your time for '.\App\Support\Week::of($returned->week_start->format('Y-m-d'))->label().' was sent back: “'.$returned->review_note.'”', route('time', ['week' => $returned->week_start->format('Y-m-d')]), 'Fix it'] : null,
  $awaiting ? [$awaiting === 1 ? 'One timesheet is waiting for your approval' : $awaiting.' timesheets are waiting for your approval', route('approvals'), 'Review'] : null,
  $late?->isNotEmpty() ? ['Last week’s time is missing from '.$late->pluck('name')->join(', ', ' and '), route('approvals').'#late', 'Follow up'] : null,
]))
@if ($todo)<section><h2>Waiting for you</h2><ul class="do">@foreach ($todo as [$text, $url, $label])<li><span>{{ $text }}</span><a href="{{ $url }}">{{ $label }}</a></li>@endforeach</ul></section>@endif
<section><div class="row" style="justify-content:space-between"><h2>{{ $me->isPartner() ? 'Open engagements' : 'Your engagements' }}</h2><x-key /></div>
@if ($engagements->isEmpty())<p class="muted">Nothing is open yet. @if ($me->leads())<a href="{{ route('engagements.create') }}">Create the first engagement</a>@else Your manager will add you to an engagement.@endif</p>
@else<x-portfolio :engagements="$engagements" :perf="$perf" />@endif</section>
</div>
</x-layout>
