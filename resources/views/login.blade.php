<x-door title="Sign in" :firm="$firm">
  <form method="post" action="/login">@csrf
    <h1>Sign in</h1>
    <x-field name="email" label="Work email" type="email" autocomplete="username" required autofocus />
    <x-field name="password" label="Password" type="password" autocomplete="current-password" required />
    <label class="check"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label>
    <button class="btn">Sign in</button>
    <p class="small muted">Forgotten your password? Ask a partner at your firm to send you a new link.</p>
    @if (config('practicedesk.demo'))<div class="note warn" style="margin:0"><strong>Demo sign-ins</strong><br>Partner: amina@mlima.example<br>Manager: daniel@mlima.example<br>Staff: brian@mlima.example<br>Another firm: joseph@harbour.example<br>Password: {{ \Database\Seeders\DemoSeeder::PASSWORD }}</div>@endif
  </form>
</x-door>
