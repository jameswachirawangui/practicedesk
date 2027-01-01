@props(['line', 'days', 'locked'])
<tr data-line data-phase="{{ $line['phase_id'] }}" data-internal="{{ $line['internal'] }}">
<td><strong class="t">{{ $line['title'] }}</strong><span class="sub">{{ $line['detail'] }}</span>
@if (! $locked)<input class="noted" value="{{ $line['note'] }}" maxlength="300" placeholder="Note (optional)" data-name="Note" aria-label="Note, {{ $line['title'] }}, {{ $line['detail'] }}">
@elseif ($line['note'])<span class="sub">{{ $line['note'] }}</span><input class="noted" type="hidden" value="">@endif</td>
@foreach ($days as $i => $d)
@php($h = $line['hours'][$d->format('Y-m-d')] ?? null)
<td class="h d{{ $i }}"><input inputmode="decimal" autocomplete="off" maxlength="5" value="{{ $h ? hrs($h) : '' }}" data-name="{{ $d->format('l') }}" aria-label="{{ $d->format('l') }}, {{ $line['title'] }}, {{ $line['detail'] }}" @readonly($locked)></td>
@endforeach
<td class="num total"></td><td>@unless ($locked)<button class="x" type="button" aria-label="Remove {{ $line['title'] }}, {{ $line['detail'] }}">×</button>@endunless</td></tr>
