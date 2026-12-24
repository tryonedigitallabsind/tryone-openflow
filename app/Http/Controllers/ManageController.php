<?php

namespace App\Http\Controllers;

use App\Engine\NodeRegistry;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Credential;
use App\Models\Execution;
use App\Models\Record;
use App\Models\User;
use App\Models\Workflow;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Templates;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ManageController extends Controller
{
    public function dashboard(Request $request)
    {
        $ws = $this->ws($request);
        $workflows = Workflow::where('workspace_id', $ws)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $runs = Execution::where('workspace_id', $ws)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $since = now()->subDays(13)->startOfDay();
        $trend = [];
        for ($i = 0; $i < 14; $i++) {
            $trend[$since->copy()->addDays($i)->toDateString()] = ['success' => 0, 'failed' => 0];
        }
        Execution::where('workspace_id', $ws)->where('created_at', '>=', $since)->whereIn('status', ['success', 'failed'])
            ->select('id', 'status', 'created_at')->chunkById(1000, function ($rows) use (&$trend) {
                foreach ($rows as $r) {
                    $day = $r->created_at->toDateString();
                    isset($trend[$day]) && $trend[$day][$r->status]++;
                }
            });
        $performance = Execution::where('executions.workspace_id', $ws)->whereIn('executions.status', ['success', 'failed'])
            ->join('workflows', 'workflows.id', '=', 'executions.workflow_id')
            ->groupBy('workflows.id', 'workflows.name')
            ->selectRaw("workflows.id, workflows.name, count(*) as runs, sum(case when executions.status = 'success' then 1 else 0 end) as successes, avg(executions.duration_ms) as avg_ms")
            ->orderByDesc('runs')->limit(10)->get();

        return [
            'workflows' => ['total' => $workflows->sum(), 'active' => $workflows['active'] ?? 0,
                'inactive' => $workflows->sum() - ($workflows['active'] ?? 0)],
            'executions' => ['total' => $runs->sum(), 'success' => $runs['success'] ?? 0, 'failed' => $runs['failed'] ?? 0,
                'running' => ($runs['running'] ?? 0) + ($runs['pending'] ?? 0), 'waiting' => $runs['waiting'] ?? 0],
            'trend' => collect($trend)->map(fn ($v, $k) => ['date' => $k] + $v)->values(),
            'performance' => $performance,
            'recent' => Execution::where('workspace_id', $ws)->with('workflow:id,name')->latest('id')->limit(8)
                ->get(['id', 'workflow_id', 'status', 'trigger', 'created_at']),
        ];
    }

    public function nodes(NodeRegistry $registry)
    {
        return $registry->catalogue();
    }

    public function templates()
    {
        return array_map(fn ($t) => array_diff_key($t, ['definition' => 1]) + ['nodes' => count($t['definition']['nodes'])], Templates::all());
    }

    public function useTemplate(Request $request, string $key, WorkflowController $workflows)
    {
        $t = collect(Templates::all())->firstWhere('key', $key);
        abort_unless($t, 404);
        $graph = app(\App\Engine\Definition::class)->clean($t['definition']);
        $w = $workflows->create($request, ['name' => $t['name'], 'description' => $t['description'], 'category' => $t['category']], $graph);
        $this->audit($request, 'template.used', $key);

        return response()->json(['id' => $w->id], 201);
    }

    private const CREDENTIAL_FIELDS = [
        'bearer' => ['token' => 'required|string|max:4000'],
        'basic' => ['username' => 'required|string|max:200', 'password' => 'required|string|max:2000'],
        'header' => ['header' => ['required', 'regex:/^[A-Za-z0-9\-]{1,60}$/'], 'value' => 'required|string|max:4000'],
        'smtp' => ['host' => 'required|string|max:200', 'port' => 'required|integer|in:25,465,587,2525',
            'username' => 'nullable|string|max:200', 'password' => 'nullable|string|max:2000', 'from' => 'required|email'],
    ];

    public function credentials(Request $request)
    {
        // Secret values are never sent back.
        return Credential::where('workspace_id', $this->ws($request))->orderBy('name')->get(['id', 'name', 'type', 'created_at']);
    }

    public function saveCredential(Request $request, ?int $id = null)
    {
        $existing = $id ? Credential::where('workspace_id', $this->ws($request))->findOrFail($id) : null;
        $base = $request->validate([
            'name' => ['required', 'string', 'max:80', \Illuminate\Validation\Rule::unique('credentials')->where('workspace_id', $this->ws($request))->ignore($id)],
            'type' => 'required|in:bearer,basic,header,smtp',
        ]);
        $rules = [];
        foreach (self::CREDENTIAL_FIELDS[$base['type']] as $key => $rule) {
            $rules["data.$key"] = $rule;
        }
        $data = $request->validate($rules)['data'] ?? [];
        $values = $base + ['workspace_id' => $this->ws($request), 'data' => $data];
        $credential = $existing ? tap($existing)->update($values) : Credential::create($values);
        $this->audit($request, $existing ? 'credential.updated' : 'credential.created', $credential->name);

        return response()->json($credential->only('id', 'name', 'type'), $existing ? 200 : 201);
    }

    public function deleteCredential(Request $request, int $id)
    {
        $c = Credential::where('workspace_id', $this->ws($request))->findOrFail($id);
        $this->audit($request, 'credential.deleted', $c->name);
        $c->delete();

        return ['ok' => true];
    }

    public function records(Request $request)
    {
        return Record::where('workspace_id', $this->ws($request))->when($request->query('collection'), fn ($q, $v) => $q->where('collection', $v))
            ->latest('id')->paginate(50);
    }

    public function createRecord(Request $request, \App\Services\Dispatcher $dispatcher)
    {
        $data = $request->validate(['collection' => 'required|string|max:60', 'data' => 'required|array']);
        abort_if(Record::where('workspace_id', $this->ws($request))->count() >= 10000, 422, 'The data store is full.');
        $record = Record::create($data + ['workspace_id' => $this->ws($request), 'created_at' => now()]);
        $dispatcher->record($record, 0);

        return response()->json($record, 201);
    }

    public function deleteRecord(Request $request, int $id)
    {
        Record::where('workspace_id', $this->ws($request))->findOrFail($id)->delete();

        return ['ok' => true];
    }

    public function createWorkspace(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:80']);
        $w = Workspace::create($data);
        WorkspaceMember::create(['workspace_id' => $w->id, 'user_id' => $request->user()->id, 'role' => 'admin']);
        $request->user()->forceFill(['current_workspace_id' => $w->id])->save();

        return response()->json($w, 201);
    }

    public function switch(Request $request)
    {
        $id = (int) $request->input('workspace');
        abort_unless(WorkspaceMember::where('user_id', $request->user()->id)->where('workspace_id', $id)->exists(), 404);
        $request->user()->forceFill(['current_workspace_id' => $id])->save();

        return ['ok' => true];
    }

    public function workspace(Request $request)
    {
        $w = Workspace::findOrFail($this->ws($request));

        return ['id' => $w->id, 'name' => $w->name, 'members' => $w->members()->with('user:id,name,email')->get()
            ->map(fn ($m) => ['id' => $m->id, 'role' => $m->role] + $m->user->only('name', 'email'))];
    }

    public function renameWorkspace(Request $request)
    {
        $this->adminOnly($request);
        Workspace::findOrFail($this->ws($request))->update($request->validate(['name' => 'required|string|max:80']));

        return ['ok' => true];
    }

    public function addMember(Request $request)
    {
        $this->adminOnly($request);
        $data = $request->validate(['email' => 'required|email', 'role' => 'required|in:admin,member,viewer']);
        $user = User::where('email', $data['email'])->first();
        abort_unless($user, 422, 'No account has that email. Ask them to register first.');
        WorkspaceMember::updateOrCreate(['workspace_id' => $this->ws($request), 'user_id' => $user->id], ['role' => $data['role']]);
        $this->keepAnAdmin($request);
        $this->audit($request, 'member.saved', $data['email'].' as '.$data['role']);

        return ['ok' => true];
    }

    public function removeMember(Request $request, int $id)
    {
        $this->adminOnly($request);
        $m = WorkspaceMember::where('workspace_id', $this->ws($request))->findOrFail($id);
        abort_if($m->role === 'admin' && WorkspaceMember::where('workspace_id', $m->workspace_id)->where('role', 'admin')->count() < 2, 422, 'A workspace needs an admin.');
        ApiToken::where('user_id', $m->user_id)->where('workspace_id', $m->workspace_id)->delete();
        $m->delete();
        $this->audit($request, 'member.removed', "#{$id}");

        return ['ok' => true];
    }

    private function keepAnAdmin(Request $request): void
    {
        if (! WorkspaceMember::where('workspace_id', $this->ws($request))->where('role', 'admin')->exists()) {
            WorkspaceMember::where('workspace_id', $this->ws($request))->where('user_id', $request->user()->id)->update(['role' => 'admin']);
            abort(422, 'A workspace needs an admin.');
        }
    }

    public function tokens(Request $request)
    {
        return ApiToken::where('user_id', $request->user()->id)->where('workspace_id', $this->ws($request))->get(['id', 'name', 'last_used_at', 'created_at']);
    }

    public function createToken(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:60']);
        $plain = 'of_'.Str::random(48);
        ApiToken::create($data + ['user_id' => $request->user()->id, 'workspace_id' => $this->ws($request), 'token_hash' => hash('sha256', $plain)]);
        $this->audit($request, 'token.created', $data['name']);

        return response()->json(['token' => $plain], 201);
    }

    public function deleteToken(Request $request, int $id)
    {
        ApiToken::where('user_id', $request->user()->id)->findOrFail($id)->delete();

        return ['ok' => true];
    }

    public function audits(Request $request)
    {
        $this->adminOnly($request);

        return AuditLog::where('workspace_id', $this->ws($request))->latest('id')->limit(200)->get();
    }
}
