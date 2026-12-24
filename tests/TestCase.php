<?php

namespace Tests;

use App\Models\User;
use App\Models\Workflow;
use App\Support\SafeHttp;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Tests never touch real DNS: *.internal is private, everything else is public.
        SafeHttp::$resolver = fn (string $host) => str_ends_with($host, '.internal') ? ['10.0.0.5'] : ['93.184.216.34'];
    }

    protected function tearDown(): void
    {
        SafeHttp::$resolver = null;
        parent::tearDown();
    }

    protected function signUp(string $email = 'asha@example.com'): User
    {
        $this->app['auth']->forgetGuards();
        $this->postJson('/auth/register', ['name' => 'Asha', 'email' => $email, 'password' => 'a-long-test-password'])->assertCreated();

        return User::where('email', $email)->firstOrFail();
    }

    /** Creates a workflow from [id, type, config, extra] nodes and [from, to, port] edges. */
    protected function flow(array $nodes, array $edges = [], bool $active = false): Workflow
    {
        $definition = [
            'nodes' => array_map(fn ($n) => ['id' => $n[0], 'type' => $n[1], 'config' => $n[2] ?? []] + ($n[3] ?? []), $nodes),
            'edges' => array_map(fn ($e) => ['from' => $e[0], 'to' => $e[1], 'port' => $e[2] ?? 'main'], $edges),
        ];
        $id = $this->postJson('/app-api/workflows', ['name' => 'Test', 'definition' => $definition])->assertCreated()->json('id');
        if ($active) {
            $this->postJson("/app-api/workflows/{$id}/status", ['status' => 'active'])->assertOk();
        }

        return Workflow::findOrFail($id);
    }

    protected function runFlow(Workflow $w, array $input = []): array
    {
        $id = $this->postJson("/app-api/workflows/{$w->id}/run", ['input' => $input])->assertStatus(202)->json('execution');

        return $this->getJson("/app-api/executions/{$id}")->assertOk()->json();
    }
}
