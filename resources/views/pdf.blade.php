@php($c = $firm->colors())
@php($fmt = fn ($v, $k) => match (true) { $v === null => 'Not known yet', $k === 'hours' => hrs($v), $k === 'money' => number_format($v), $k === 'percent' => percent($v), default => $v })
<!DOCTYPE html><html><head><meta charset="utf-8"><title>{{ $name }}</title><style>
@page{margin:34px 40px 46px}body{font-family:"DejaVu Sans",sans-serif;font-size:8px;color:#12232a;line-height:1.35}
.top{width:100%;border-bottom:3px solid {{ $c['accent'] }};margin-bottom:12px}.top td{border:0;padding:0 0 10px;vertical-align:bottom}h1{font-size:16px;margin:0}
.data{width:100%;border-collapse:collapse}.data th{background:{{ $c['accent'] }};color:{{ $c['on'] }};text-align:left;padding:6px 5px}.data td{padding:5px;border-bottom:1px solid #d3dcde;vertical-align:top}.data .n{text-align:right}.m{color:#52656c}</style></head><body>
<table class="top"><tr><td>@if ($logo)<img src="{{ $logo }}" style="max-height:36px;max-width:190px"><br>@endif<strong style="font-size:10px">{{ $firm->name }}</strong></td><td style="text-align:right"><h1>{{ $name }}</h1>{{ $from->format('j M Y') }} to {{ $to->format('j M Y') }}</td></tr></table>
<table class="data"><thead><tr>@foreach ($columns as $n => $k)<th class="{{ $k === 'text' ? '' : 'n' }}">{{ $n }}@if ($k === 'money') ({{ $firm->currency }})@endif</th>@endforeach</tr></thead><tbody>
@forelse ($rows as $r)<tr>@foreach (array_values($columns) as $i => $k)<td class="{{ $k === 'text' ? '' : 'n' }}">{{ $fmt($r[$i], $k) }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columns) }}">Nothing to report for these dates.</td></tr>@endforelse
</tbody></table><p class="m">{{ $note }} Prepared by {{ $by }} on {{ now()->format('j M Y, H:i') }}.</p></body></html>
