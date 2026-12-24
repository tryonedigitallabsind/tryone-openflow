<?php

namespace Tests\Feature;

use App\Models\Execution;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WebhookAndWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signUp();
    }

    private function hook(string $path, string $body, array $server = []): TestResponse
    {
        return $this->call('POST', $path, [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], $body);
    }

    public function test_webhook_runs_and_can_answer(): void
    {
        $w = $this->flow([
            ['t', 'trigger.webhook', ['method' => 'POST', 'auth' => 'none', 'required' => 'name']],
            ['r', 'webhook.response', ['status' => 201, 'body' => '{"hello": "{{ trigger.body.name }}"}']],
        ], [['t', 'r']], true);
        $path = '/hooks/'.$w->webhook_token;

        $this->hook($path, '{"name":"Choden"}')->assertStatus(201)->assertExactJson(['hello' => 'Choden']);
        $this->hook($path, '{}')->assertStatus(422);
        $this->hook($path, '{broken')->assertStatus(400);
        $this->get($path)->assertStatus(405);
        $this->assertSame(1, Execution::count());
        $this->assertCount(4, $this->getJson("/app-api/workflows/{$w->id}/webhook-logs")->json());

        $this->postJson("/app-api/workflows/{$w->id}/status", ['status' => 'draft']);
        $this->hook($path, '{"name":"x"}')->assertNotFound();
    }

    public function test_webhook_signature_and_token(): void
    {
        $w = $this->flow([['t', 'trigger.webhook', ['method' => 'POST', 'auth' => 'hmac']]], [], true);
        $path = '/hooks/'.$w->webhook_token;
        $body = '{"a":1}';
        $this->hook($path, $body)->assertUnauthorized();
        $this->hook($path, $body, ['HTTP_X_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, $w->webhook_secret)])->assertStatus(202);

        $rotated = $this->postJson("/app-api/workflows/{$w->id}/webhook")->assertOk()->json();
        $this->hook($path, $body)->assertNotFound();
        $this->assertNotSame($w->webhook_secret, $rotated['secret']);
    }

    public function test_webhook_is_rate_limited(): void
    {
        config(['openflow.webhook_per_minute' => 3]);
        $w = $this->flow([['t', 'trigger.webhook', ['method' => 'POST', 'auth' => 'none']]], [], true);
        for ($i = 0; $i < 3; $i++) {
            $this->hook('/hooks/'.$w->webhook_token, '{}')->assertStatus(202);
        }
        $this->hook('/hooks/'.$w->webhook_token, '{}')->assertStatus(429);
    }

    public function test_loops_unknown_nodes_and_bad_connections_are_refused(): void
    {
        $post = fn (array $nodes, array $edges) => $this->postJson('/app-api/workflows', ['name' => 'x', 'definition' => compact('nodes', 'edges')]);
        $text = fn (string $id) => ['id' => $id, 'type' => 'data.text'];
        $post([$text('a'), $text('b')], [['from' => 'a', 'to' => 'b'], ['from' => 'b', 'to' => 'a']])->assertStatus(422);
        $post([['id' => 'a', 'type' => 'shell.exec']], [])->assertStatus(422);
        $post([$text('a')], [['from' => 'a', 'to' => 'zzz']])->assertStatus(422);
    }

    public function test_activation_needs_a_complete_workflow(): void
    {
        $w = $this->flow([['g', 'http.get', []]]);
        $errors = $this->postJson("/app-api/workflows/{$w->id}/status", ['status' => 'active'])->assertStatus(422)->json('errors');
        $this->assertNotEmpty($errors);
        $this->assertSame('draft', $w->fresh()->status);
    }

    public function test_versions_clone_export_and_import(): void
    {
        $w = $this->flow([['t', 'trigger.manual']]);
        $definition = $w->definition;
        $definition['nodes'][0]['name'] = 'Changed';
        $this->putJson("/app-api/workflows/{$w->id}", ['definition' => $definition])->assertOk()->assertJsonPath('version', 2);
        $this->postJson("/app-api/workflows/{$w->id}/versions/1")->assertOk()->assertJsonPath('version', 3)->assertJsonPath('definition.nodes.0.name', '');

        $this->postJson("/app-api/workflows/{$w->id}/duplicate")->assertCreated()->assertJsonPath('name', 'Test (copy)');
        $file = $this->getJson("/app-api/workflows/{$w->id}/export")->assertOk()->json();
        $this->postJson('/app-api/workflows/import', $file)->assertCreated()->assertJsonPath('status', 'draft');
        $this->postJson('/app-api/workflows/import', ['format' => 'other'])->assertStatus(422);
    }

    public function test_dashboard_counts_are_real(): void
    {
        $this->runFlow($this->flow([['t', 'trigger.manual']]));
        $this->flow([['t', 'trigger.manual']], [], true);
        $d = $this->getJson('/app-api/dashboard')->assertOk()->json();
        $this->assertSame(['total' => 2, 'active' => 1, 'inactive' => 1], $d['workflows']);
        $this->assertSame(1, $d['executions']['success']);
        $this->assertSame(1, end($d['trend'])['success']);
    }
}
