@props(['used', 'forecast', 'budget', 'health' => 'on_track'])
@php($scale = max($used, $forecast, $budget, 0.01))
<div class="rail {{ $health }}" role="img" aria-label="{{ hrs($used) }} hours used, forecast {{ hrs(round($forecast)) }}, budget {{ hrs($budget) }}">
<b style="width:{{ round($used / $scale * 100, 2) }}%"></b>@if ($forecast > $used)<i style="left:{{ round($used / $scale * 100, 2) }}%;width:{{ round(($forecast - $used) / $scale * 100, 2) }}%"></i>@endif<u style="left:{{ round($budget / $scale * 100, 2) }}%"></u></div>
