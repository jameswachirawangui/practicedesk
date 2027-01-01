<?php

use App\Support\Tenant;

function money(float|int|string|null $n): string
{
    return (Tenant::firm()?->currency ?? 'KES').' '.number_format((float) $n);
}

/** 12, 12.5 or 12.25: only as many decimals as needed. */
function hrs(float|int|string|null $n): string
{
    return rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
}

function percent(?float $n): string
{
    return $n === null ? 'Not known yet' : round($n * 100).'%';
}

/** Add one line to the firm's activity record. */
function record_activity(string $summary): void
{
    App\Models\Activity::create(['user_id' => auth()->id(), 'summary' => Illuminate\Support\Str::limit($summary, 390)]);
}
