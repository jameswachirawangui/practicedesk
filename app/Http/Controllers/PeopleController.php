<?php

namespace App\Http\Controllers;

use App\Models\Grade;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PeopleController extends Controller
{
    public function index()
    {
        return view('people.index', ['people' => User::inFirm()->with('grade', 'lineManager')->orderByDesc('active')->orderBy('name')->get()]);
    }

    public function create()
    {
        return $this->form(new User(['role' => 'staff', 'weekly_hours' => 40, 'active' => true]));
    }

    public function edit(User $user)
    {
        return $this->form($user);
    }

    public function store(Request $request)
    {
        $user = User::create($this->validated($request));
        record_activity("Added {$user->name} as ".config('practicedesk.roles')[$user->role]);

        return redirect()->route('people.edit', $user)->with('link', self::newLink($user))->with('status', "{$user->name} added.");
    }

    public function update(Request $request, User $user)
    {
        DB::transaction(function () use ($request, $user) {
            $data = $this->validated($request, $user);
            $partners = User::inFirm()->where('role', 'partner')->where('active', true)->lockForUpdate()->pluck('id');
            if ($partners->all() === [$user->id] && ($data['role'] !== 'partner' || ! $data['active'])) {
                throw ValidationException::withMessages(['role' => 'This is the only active partner. Make someone else a partner first.']);
            }
            $user->update($data);
            if (! $user->active) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            record_activity("Updated {$user->name}: ".config('practicedesk.roles')[$user->role].($user->active ? '' : ', deactivated'));
        });

        return redirect()->route('people.index')->with('status', 'Changes saved.');
    }

    public function link(User $user)
    {
        abort_unless($user->active, 422);
        record_activity("Created a new password link for {$user->name}");

        return redirect()->route('people.edit', $user)->with('link', self::newLink($user));
    }

    public static function newLink(User $user): string
    {
        return route('welcome', ['token' => Password::broker()->createToken($user), 'email' => $user->email]);
    }

    private function form(User $user)
    {
        return view('people.form', [
            'person' => $user, 'grades' => Grade::orderByDesc('charge_rate')->get(),
            'managers' => User::inFirm()->whereIn('role', ['partner', 'manager'])->where('active', true)->where('id', '!=', $user->id ?? 0)->orderBy('name')->get(),
        ]);
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $ours = fn (string $t) => Rule::exists($t, 'id')->where('firm_id', Tenant::id());

        return $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($user)],
            'role' => ['required', Rule::in(array_keys(config('practicedesk.roles')))],
            'grade_id' => ['required', $ours('grades')],
            'manager_id' => ['nullable', Rule::notIn([$user?->id]), $ours('users')->whereIn('role', ['partner', 'manager'])],
            'weekly_hours' => 'required|numeric|min:1|max:80',
        ], ['email.unique' => 'This email already has an account.']) + ['active' => $user ? $request->boolean('active') : true];
    }
}
