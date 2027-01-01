@props(['engagements', 'perf'])
@php($lead = auth()->user()->leads())
<table class="cards"><thead><tr><th>Engagement</th><th style="width:34%">Hours against budget</th><th>Status</th>@if ($lead)<th class="num">Recovery</th>@endif<th class="num">Due</th></tr></thead><tbody>
@foreach ($engagements as $e)
@php($p = $perf[$e->id])
<tr><td><a class="main" href="{{ route('engagements.show', $e) }}">{{ $e->client->name }}</a><span class="sub">{{ $e->name }}, {{ $e->manager->name }}</span></td>
<td class="wide"><x-rail :used="$p->used" :forecast="$p->forecast" :budget="$p->budget" :health="$p->health" /><span class="small">{{ hrs($p->used) }} of {{ hrs($p->budget) }} hours used, heading for {{ hrs(round($p->forecast)) }}</span></td>
<td data-l="Status"><span><span class="tag {{ $p->health }}">{{ \App\Support\Performance::LABELS[$p->health] }}</span>@if ($p->health !== 'on_track')<span class="sub">{{ $p->reason }}</span>@endif</span></td>
@if ($lead)<td class="num {{ $p->recovery !== null && $p->recovery < .75 && auth()->user()->can('run', $e) ? 'low' : '' }}" data-l="Recovery">@can('run', $e){{ percent($p->recovery) }}@else<span class="muted">Hidden</span>@endcan</td>@endif
<td class="num" data-l="Due">{{ $e->due_on->format('j M') }}</td></tr>
@endforeach
</tbody></table>
