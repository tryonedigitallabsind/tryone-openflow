<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function ws(Request $request): int
    {
        return (int) $request->attributes->get('workspace');
    }

    protected function adminOnly(Request $request): void
    {
        abort_unless($request->attributes->get('role') === 'admin', 403, 'Only a workspace admin can do this.');
    }

    protected function audit(Request $request, string $action, string $detail = ''): void
    {
        AuditLog::create(['workspace_id' => $this->ws($request), 'user_id' => $request->user()?->id,
            'action' => $action, 'detail' => mb_substr($detail, 0, 200), 'created_at' => now()]);
    }
}
