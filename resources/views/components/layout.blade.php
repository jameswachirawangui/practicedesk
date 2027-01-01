@props(['title'])
@php($me = auth()->user())
@php($firm = \App\Support\Tenant::firm())
@php($waiting = $me->leads() ? \App\Models\Timesheet::reviewableBy($me)->where('status', 'submitted')->count() : 0)
@php($links = array_filter([
    ['overview', 'Overview', 'overview', true], ['time', 'My time', 'time', true], ['engagements', 'Engagements', 'engagements*', true],
    ['approvals', 'Approvals', 'approvals*', $me->leads()], ['clients.index', 'Clients', 'clients.*', $me->leads()], ['reports', 'Reports', 'reports', $me->leads()],
    ['people.index', 'People', 'people.*', $me->isPartner()], ['settings', 'Settings', 'settings', $me->isPartner()], ['activity', 'Activity', 'activity', $me->isPartner()],
], fn ($l) => $l[3]))
<!DOCTYPE html>
<html lang="en">
<head><x-head :title="$title" :firm="$firm" /></head>
<body>
<a class="skip" href="#main">Skip to content</a>
<div class="app">
  <header class="side">
    <a class="brand" href="/"><x-logo :firm="$firm" /></a>
    <nav aria-label="Main">
      @foreach ($links as [$route, $label, $match])
      <a href="{{ route($route) }}" @if (request()->routeIs($match)) aria-current="page" @endif>{{ $label }}@if ($route === 'approvals' && $waiting)<span class="count">{{ $waiting }}<span class="skip"> waiting</span></span>@endif</a>
      @endforeach
    </nav>
    <div class="who"><strong>{{ $me->name }}</strong><span class="muted role">{{ config('practicedesk.roles')[$me->role] }}</span>
      <form method="post" action="{{ route('logout') }}">@csrf<button class="linkish">Sign out</button></form></div>
  </header>
  <main id="main">
    @if (config('practicedesk.demo'))<div class="note warn">This is a demo. Every firm, person and figure is made up, and changes are erased regularly.</div>@endif
    @if (session('status'))<div class="note ok" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="note bad" role="alert"><strong>Nothing was saved. Fix this first:</strong><ul>@foreach (array_unique($errors->all()) as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
    {{ $slot }}
  </main>
</div>
<script src="/js/app.js?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
</body>
</html>
