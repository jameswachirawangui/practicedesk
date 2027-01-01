<x-layout :title="$sheet->user->name.'’s time'">
<div class="head"><div><h1>{{ $sheet->user->name }}</h1><p>{{ $week->label() }}, {{ hrs($sheet->entries->sum('hours')) }} of {{ hrs($sheet->user->weekly_hours) }} hours <span class="tag {{ $sheet->status }}">{{ \App\Models\Timesheet::LABELS[$sheet->status] }}</span></p></div><a href="{{ route('approvals') }}">Back to approvals</a></div>
<div class="scroll"><table><thead><tr><th style="min-width:210px">Work</th>@foreach ($week->days() as $d)<th class="num">{{ $d->format('D j') }}</th>@endforeach<th class="num">Total</th></tr></thead><tbody>
@foreach ($lines as $l)<tr><td><strong>{{ $l['title'] }}</strong><span class="sub">{{ $l['detail'] }}</span>@if ($l['note'])<span class="sub">“{{ $l['note'] }}”</span>@endif</td>@foreach ($week->days() as $d)<td class="num">{{ isset($l['hours'][$k = $d->format('Y-m-d')]) ? hrs($l['hours'][$k]) : '' }}</td>@endforeach<td class="num"><strong>{{ hrs(array_sum($l['hours'])) }}</strong></td></tr>@endforeach
</tbody></table></div>
@if ($sheet->review_note)<p style="margin-top:18px"><strong>Note from {{ $sheet->reviewer?->name }}:</strong> {{ $sheet->review_note }}</p>@endif
@if ($sheet->status === 'submitted' || ($sheet->status === 'approved' && auth()->user()->isPartner()))
<form class="form" method="post" action="{{ route('approvals.decide', $sheet) }}" style="margin-top:28px">@csrf
<div><label for="review_note">{{ $sheet->status === 'approved' ? 'Why are you reopening it?' : 'Note' }}</label><textarea id="review_note" name="review_note" maxlength="500">{{ old('review_note') }}</textarea><p class="hint">Needed if you send it back, so they know what to change.</p></div>
<div class="row">@if ($sheet->status === 'submitted')<button class="btn" name="decision" value="approved">Approve</button>@endif<button class="btn plain" name="decision" value="returned">{{ $sheet->status === 'approved' ? 'Reopen and send back' : 'Send back' }}</button></div></form>
@endif</x-layout>
