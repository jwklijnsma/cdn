<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('users.index', ['users' => User::query()->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('users.form', ['user' => new User(['role' => 'viewer', 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $user = User::create($data);
        Audit::log('user.created', $user->email, ['role' => $user->role]);

        return redirect()->route('users.index')->with('ok', "User {$user->email} created.");
    }

    public function edit(User $user): View
    {
        return view('users.form', ['user' => $user]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);
        $self = $user->is($request->user());
        if ($self && ($data['role'] !== 'admin' || ! $data['is_active'])) {
            return back()->withInput()->withErrors(['role' => 'You cannot demote or disable your own account.']);
        }
        if ($user->role === 'admin' && $user->is_active && ($data['role'] !== 'admin' || ! $data['is_active']) && $this->isLastAdmin($user)) {
            return back()->withInput()->withErrors(['role' => 'This is the last active administrator.']);
        }
        if (($data['password'] ?? null) === null) {
            unset($data['password']);
        }
        $user->fill($data)->save();
        if (isset($data['password']) || ! $user->is_active) {
            $user->endSessions($self ? $request->session()->getId() : null);
        }
        Audit::log('user.updated', $user->email, ['role' => $user->role, 'active' => $user->is_active, 'password' => isset($data['password'])]);

        return redirect()->route('users.index')->with('ok', "User {$user->email} saved.");
    }

    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        $user->forceFill([
            'two_factor_secret' => null, 'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null, 'two_factor_last_step' => null,
        ])->save();
        $user->endSessions($user->is($request->user()) ? $request->session()->getId() : null);
        Audit::log('user.2fa_reset', $user->email);

        return back()->with('ok', "Two-factor authentication reset for {$user->email}.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('warn', 'You cannot delete your own account.');
        }
        if ($user->role === 'admin' && $user->is_active && $this->isLastAdmin($user)) {
            return back()->with('warn', 'This is the last active administrator.');
        }
        $user->endSessions();
        $user->delete();
        Audit::log('user.deleted', $user->email);

        return redirect()->route('users.index')->with('ok', "User {$user->email} deleted.");
    }

    private function isLastAdmin(User $user): bool
    {
        return ! User::query()->where('role', 'admin')->where('is_active', true)->whereKeyNot($user->id)->exists();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user): array
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'role' => ['required', Rule::in(User::ROLES)],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(config('cdn.password_min'))],
        ]);
        $data['is_active'] = $user ? $request->boolean('is_active') : true;

        return $data;
    }
}
