@props(['title', 'firm' => null])
<!DOCTYPE html>
<html lang="en">
<head><x-head :title="$title" :firm="$firm" /></head>
<body>
<div class="door">
  <main class="in" style="max-width:none">
    <div class="brand" style="padding:0"><x-logo :firm="$firm" /></div>
    {{ $slot }}
    @if ($firm && config('practicedesk.powered_by'))<p class="small muted" style="margin-top:34px">Powered by {{ config('practicedesk.name') }}</p>@endif
  </main>
  <div class="out" aria-hidden="true">
    <svg viewBox="0 0 600 230" preserveAspectRatio="xMinYMid meet"><g fill="currentColor"><rect y="8" width="330" height="34"/><rect y="66" width="452" height="34"/><rect y="124" width="250" height="34"/><rect y="182" width="96" height="34"/></g>
      <g fill="none" stroke="currentColor" stroke-width="2"><path d="M330 9h58v32h-58M452 67h110v32H452M250 125h150v32H250M96 183h262v32H96"/><path d="M340 41l14-32M356 41l14-32M372 41l14-32M464 99l14-32M480 99l14-32M496 99l14-32M512 99l14-32M528 99l14-32M544 99l14-32M262 157l14-32M278 157l14-32M294 157l14-32M310 157l14-32M326 157l14-32M342 157l14-32M358 157l14-32M374 157l14-32"/></g><path d="M470 0v230" stroke="#ffd84d" stroke-width="7"/></svg>
    <p>See the overrun while you can still prevent it.</p>
  </div>
</div>
</body>
</html>
