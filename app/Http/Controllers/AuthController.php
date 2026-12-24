<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as Rule;

class AuthController extends Controller
{
    public function state(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return ['user' => null, 'registration' => config('openflow.registration') || ! User::exists()];
        }
        $memberships = WorkspaceMember::where('user_id', $user->id)->get();
        $current = $memberships->firstWhere('workspace_id', $user->current_workspace_id) ?? $memberships->first();
        $names = Workspace::whereIn('id', $memberships->pluck('workspace_id'))->pluck('name', 'id');

        return ['user' => $user->only('id', 'name', 'email'), 'workspace' => $current?->workspace_id, 'role' => $current?->role,
            'workspaces' => $memberships->map(fn ($m) => ['id' => $m->workspace_id, 'name' => $names[$m->workspace_id] ?? '', 'role' => $m->role])];
    }

    public function register(Request $request)
    {
        abort_unless(config('openflow.registration') || ! User::exists(), 403, 'Registration is closed.');
        $data = $request->validate([
            'name' => 'required|string|max:80', 'email' => 'required|email|max:190|unique:users',
            'password' => ['required', 'string', Rule::min(10)],
        ]);
        $user = DB::transaction(function () use ($data) {
            $user = User::create($data);
            $workspace = Workspace::create(['name' => mb_substr($data['name'], 0, 60)."'s workspace"]);
            WorkspaceMember::create(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'role' => 'admin']);
            $user->forceFill(['current_workspace_id' => $workspace->id])->save();

            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();

        return response()->json(['ok' => true], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        abort_unless(Auth::attempt($data, $request->boolean('remember')), 422, 'Wrong email or password.');
        $request->session()->regenerate();

        return ['ok' => true];
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ['ok' => true];
    }

    public function forgot(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        Password::sendResetLink($request->only('email'));

        // The same answer either way, so addresses cannot be discovered.
        return ['message' => 'If that address has an account, a reset link has been sent.'];
    }

    public function reset(Request $request)
    {
        $data = $request->validate(['token' => 'required', 'email' => 'required|email', 'password' => ['required', 'confirmed', Rule::min(10)]]);
        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => \Illuminate\Support\Str::random(60)])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            \App\Models\ApiToken::where('user_id', $user->id)->delete();
        });
        abort_unless($status === Password::PASSWORD_RESET, 422, 'The reset link is not valid any more.');

        return ['ok' => true];
    }

    public function profile(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:80',
            'email' => 'required|email|max:190|unique:users,email,'.$request->user()->id, 'current' => 'required|string']);
        abort_unless(Hash::check($data['current'], $request->user()->password), 422, 'The current password is wrong.');
        $request->user()->update(['name' => $data['name'], 'email' => $data['email']]);

        return ['ok' => true];
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current' => 'required|string', 'password' => ['required', Rule::min(10)]]);
        abort_unless(Hash::check($data['current'], $request->user()->password), 422, 'The current password is wrong.');
        $request->user()->forceFill(['password' => $data['password']])->save();
        DB::table('sessions')->where('user_id', $request->user()->id)->where('id', '!=', $request->hasSession() ? $request->session()->getId() : '')->delete();

        return ['ok' => true];
    }
}
