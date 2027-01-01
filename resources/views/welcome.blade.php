<x-door title="Choose a password" :firm="$firm">
  <form method="post" action="{{ route('welcome', $token) }}">@csrf
    <div><h1>Choose a password</h1><p class="muted" style="margin-top:6px">For {{ $user->email }}</p></div>
    <input type="hidden" name="email" value="{{ $user->email }}">
    <x-field name="password" label="New password" type="password" autocomplete="new-password" hint="At least 10 characters, with letters and numbers." required autofocus />
    <x-field name="password_confirmation" label="Type it again" type="password" autocomplete="new-password" required />
    <button class="btn">Save and sign in</button>
  </form>
</x-door>
