<?php

namespace App\Http\Controllers;

use App\Models\Firm;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function show(Request $request, ?string $slug = null)
    {
        $firm = $slug
            ? Firm::where('slug', $slug)->firstOrFail()
            : Firm::where('domain', $request->getHost())->first();

        return view('login', ['firm' => $firm]);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        // One message for every failure, so nobody can find out which addresses have accounts.
        if (! Auth::attempt([...$data, 'active' => true], $request->boolean('remember'))) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'That email and password do not match an active account.']);
        }
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    public function logout(Request $request)
    {
        $slug = $request->user()->firm->slug;
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login.firm', $slug);
    }

    public function welcome(Request $request, string $token)
    {
        $user = User::where('email', (string) $request->query('email'))->where('active', true)->first();
        abort_unless($user && Password::broker()->tokenExists($user, $token), 404);

        return view('welcome', ['user' => $user, 'firm' => $user->firm, 'token' => $token]);
    }

    public function setPassword(Request $request, string $token)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()],
        ]);
        $status = Password::broker()->reset([...$data, 'active' => true, 'token' => $token], function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            // Anyone still signed in with the old password is signed out.
            \DB::table('sessions')->where('user_id', $user->id)->delete();
            Tenant::as($user->firm, fn () => \App\Models\Activity::create(['user_id' => $user->id, 'summary' => 'Set a new password']));
            Auth::login($user);
        });
        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['password' => 'This link has expired. Ask a partner for a new one.']);
        }
        $request->session()->regenerate();

        return redirect('/');
    }

    public function logo(string $slug)
    {
        $firm = Firm::where('slug', $slug)->firstOrFail();
        abort_unless($firm->logo_path && Storage::exists($firm->logo_path), 404);

        return Storage::response($firm->logo_path, headers: ['Cache-Control' => 'public, max-age=300']);
    }
}
