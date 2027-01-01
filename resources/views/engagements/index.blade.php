<x-layout title="Engagements">
<div class="head"><h1>Engagements</h1>@can('lead')<a class="btn" href="{{ route('engagements.create') }}">New engagement</a>@endcan</div>
<form class="search"><label class="skip" for="q">Search</label><input id="q" name="q" type="search" value="{{ $q }}" placeholder="Client, name or code"><label class="skip" for="stage">Stage</label><select id="stage" name="stage" data-go><option value="open">All open</option>@foreach (config('practicedesk.stages') as $k => $n)<option value="{{ $k }}" @selected($stage === $k)>{{ $n }}</option>@endforeach</select><button class="btn plain">Search</button></form>
@if ($engagements->isEmpty())<p class="muted">{{ $q || $stage !== 'open' ? 'No engagement matches. Try another search or stage.' : 'No open engagements yet.' }}</p>
@else<x-key /><x-portfolio :engagements="$engagements" :perf="$perf" /><div class="pages">{{ $engagements->links('pages') }}</div>@endif
</x-layout>
