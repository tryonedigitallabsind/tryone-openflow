<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\User;
use App\Models\WorkspaceMember;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Signs in (session or API token), picks the workspace and enforces the role: readers may only
 * read. Every query afterwards is limited to the chosen workspace.
 */
class Workspace
{
    public function handle(Request $request, Closure $next, string $mode = 'session')
    {
        if ($mode === 'token') {
            $token = ApiToken::where('token_hash', hash('sha256', (string) $request->bearerToken()))->first();
            abort_unless($token, 401, 'A valid API token is required.');
            $token->forceFill(['last_used_at' => now()])->save();
            $user = User::findOrFail($token->user_id);
            Auth::onceUsingId($user->id);
            $member = WorkspaceMember::where('user_id', $user->id)->where('workspace_id', $token->workspace_id)->first();
        } else {
            $user = $request->user();
            abort_unless($user, 401, 'Please sign in.');
            $member = WorkspaceMember::where('user_id', $user->id)->where('workspace_id', $user->current_workspace_id)->first()
                ?? WorkspaceMember::where('user_id', $user->id)->first();
        }
        abort_unless($member, 403, 'You are not a member of a workspace.');
        $request->attributes->set('workspace', $member->workspace_id);
        $request->attributes->set('role', $member->role);
        $own = $request->is('*/profile', '*/password', '*/switch', '*/workspaces');
        abort_if($member->role === 'viewer' && ! $request->isMethodSafe() && ! $own, 403, 'Your role is read only.');

        return $next($request);
    }
}
