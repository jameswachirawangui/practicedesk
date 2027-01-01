@props(['firm' => null])
@if ($firm?->logo_path)
<img src="{{ route('logo', $firm->slug) }}?v={{ $firm->updated_at->timestamp }}" alt="{{ $firm->name }}">
@elseif ($firm)
<span class="mono" aria-hidden="true">{{ $firm->initials() }}</span><span>{{ $firm->name }}</span>
@else
<svg width="36" height="36" viewBox="0 0 36 36" aria-hidden="true"><rect width="36" height="36" rx="5" fill="var(--accent)"/><path d="M8 11h11M8 18h16M8 25h7" stroke="var(--on-accent)" stroke-width="4"/><path d="M27 6v24" stroke="#ffd84d" stroke-width="3"/></svg><span>{{ config('practicedesk.name') }}</span>
@endif
