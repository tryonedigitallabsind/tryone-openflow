<?php

namespace Tests\Feature;

use App\Engine\Engine;
use App\Models\Execution;
use App\Models\Record;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signUp();
    }

    public function test_only_the_matching_branch_runs_and_data_flows(): void
    {
        $w = $this->flow([
            ['t', 'trigger.manual'],
            ['if', 'logic.if', ['rules' => [['left' => '{{ trigger.amount }}', 'operator' => 'greater', 'right' => '100']]]],
            ['big', 'data.text', ['text' => 'big {{ trigger.amount }}']],
            ['small', 'data.text', ['text' => 'small']],
        ], [['t', 'if'], ['if', 'big', 'true'], ['if', 'small', 'false']]);

        $run = $this->runFlow($w, ['amount' => 500]);

        $this->assertSame('success', $run['status']);
        $this->assertSame(['t', 'if', 'big'], array_column($run['nodes'], 'node_id'));
        $this->assertSame('big 500', $run['nodes'][2]['output']['text']);
    }

    public function test_csv_filter_map_and_file_nodes(): void
    {
        $w = $this->flow([
            ['t', 'trigger.manual'],
            ['p', 'data.csv_parse', ['text' => "name,amount\nA,5\nB,50\n=cmd,70"]],
            ['f', 'logic.filter', ['items' => '{{ input.items }}', 'rules' => [['left' => '{{ item.amount }}', 'operator' => 'greater', 'right' => '10']]]],
            ['c', 'data.csv_generate', ['items' => '{{ input.items }}']],
            ['w', 'file.write', ['file' => 'out.csv', 'content' => '{{ input.csv }}']],
            ['r', 'file.read', ['file' => 'out.csv']],
        ], [['t', 'p'], ['p', 'f'], ['f', 'c'], ['c', 'w'], ['w', 'r']]);

        $run = $this->runFlow($w);

        $this->assertSame('success', $run['status'], (string) $run['error']);
        $this->assertSame("name,amount\nB,50\n'=cmd,70\n", end($run['nodes'])['output']['body']);
    }

    public function test_file_names_cannot_leave_the_workspace_folder(): void
    {
        $w = $this->flow([['t', 'trigger.manual'], ['r', 'file.read', ['file' => '../../../.env']]], [['t', 'r']]);
        $this->assertSame('failed', $this->runFlow($w)['status']);
    }

    public function test_http_errors_are_retried_then_reported_and_can_be_resumed(): void
    {
        Http::fakeSequence()->push('no', 503)->push('no', 503)->push('no', 503)->push(['ok' => 1], 200);
        $w = $this->flow([
            ['t', 'trigger.manual'], ['v', 'data.set_variable', ['name' => 'a', 'value' => '1']],
            ['g', 'http.get', ['url' => 'https://api.example.com/x'], ['retries' => 2]],
        ], [['t', 'v'], ['v', 'g']]);

        $run = $this->runFlow($w);
        $this->assertSame('failed', $run['status']);
        $this->assertStringContainsString('503', $run['error']);
        $this->assertSame(2, $run['retries']);

        $this->postJson("/app-api/executions/{$run['id']}/resume")->assertStatus(202);
        $after = $this->getJson("/app-api/executions/{$run['id']}")->json();
        $this->assertSame('success', $after['status']);
        // The nodes that had already succeeded were not run again.
        $this->assertCount(1, array_filter($after['nodes'], fn ($n) => $n['node_id'] === 'v'));
    }

    public function test_a_client_error_is_not_retried(): void
    {
        Http::fake(['*' => Http::response('missing', 404)]);
        $w = $this->flow([['t', 'trigger.manual'], ['g', 'http.get', ['url' => 'https://api.example.com/x'], ['retries' => 3]]], [['t', 'g']]);
        $this->assertSame(0, $this->runFlow($w)['retries']);
        Http::assertSentCount(1);
    }

    public function test_error_branch_and_continue(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $w = $this->flow([
            ['t', 'trigger.manual'], ['g', 'http.get', ['url' => 'https://api.example.com/x'], ['onError' => 'branch']],
            ['ok', 'data.text', ['text' => 'fine']], ['bad', 'data.text', ['text' => '{{ input.error }}']],
        ], [['t', 'g'], ['g', 'ok'], ['g', 'bad', 'error']]);
        $run = $this->runFlow($w);
        $this->assertSame('success', $run['status']);
        $this->assertSame(['t', 'g', 'bad'], array_column($run['nodes'], 'node_id'));
    }

    public function test_delay_waits_and_resumes_once(): void
    {
        config(['queue.default' => 'database']);
        $w = $this->flow([['t', 'trigger.manual'], ['d', 'util.delay', ['seconds' => 60]], ['x', 'data.text', ['text' => 'later']]], [['t', 'd'], ['d', 'x']]);
        $id = $this->postJson("/app-api/workflows/{$w->id}/run")->json('execution');
        $engine = app(Engine::class);

        $engine->run($id);
        $this->assertSame('waiting', Execution::find($id)->status);
        $engine->run($id);   // too early: nothing happens
        $this->assertSame(2, Execution::find($id)->nodes()->count());

        $this->travel(61)->seconds();
        $engine->run($id);
        $engine->run($id);   // duplicate delivery
        $this->assertSame('success', Execution::find($id)->status);
        $this->assertSame(3, Execution::find($id)->nodes()->count());
    }

    public function test_cancel_stops_a_queued_run(): void
    {
        config(['queue.default' => 'database']);
        $w = $this->flow([['t', 'trigger.manual']]);
        $id = $this->postJson("/app-api/workflows/{$w->id}/run")->json('execution');
        $this->postJson("/app-api/executions/{$id}/cancel")->assertOk();
        app(Engine::class)->run($id);
        $this->assertSame('cancelled', Execution::find($id)->status);
        $this->assertSame(0, Execution::find($id)->nodes()->count());
        $this->postJson("/app-api/executions/{$id}/cancel")->assertStatus(409);
    }

    public function test_idempotency_key_prevents_a_second_run(): void
    {
        $w = $this->flow([['t', 'trigger.manual']]);
        $headers = ['Idempotency-Key' => 'order-7'];
        $a = $this->postJson("/app-api/workflows/{$w->id}/run", [], $headers)->json('execution');
        $b = $this->postJson("/app-api/workflows/{$w->id}/run", [], $headers)->json('execution');
        $this->assertSame($a, $b);
        $this->assertSame(1, Execution::count());
    }

    public function test_events_and_new_records_start_other_workflows(): void
    {
        $this->flow([['t', 'trigger.database', ['collection' => 'leads']], ['s', 'store.save', ['collection' => 'copies', 'data' => '{{ trigger.data }}']]], [['t', 's']], true);
        $this->flow([['t', 'trigger.event', ['event' => 'execution.failed']], ['s', 'store.save', ['collection' => 'failures', 'data' => '{{ trigger }}']]], [['t', 's']], true);

        $this->postJson('/app-api/records', ['collection' => 'leads', 'data' => ['name' => 'Bikash']])->assertCreated();
        $this->runFlow($this->flow([['t', 'trigger.manual'], ['x', 'logic.stop', ['result' => 'failed', 'message' => 'no']]], [['t', 'x']]));

        $this->assertSame(['name' => 'Bikash'], Record::where('collection', 'copies')->first()->data);
        $this->assertSame(1, Record::where('collection', 'failures')->count());
    }

    public function test_scheduler_runs_due_workflows_once(): void
    {
        $this->travelTo('2026-01-01 03:00:00');   // 08:30 in Kolkata
        $w = $this->flow([['t', 'trigger.schedule', ['cron' => '0 9 * * *', 'timezone' => 'Asia/Kolkata']]], [], true);
        $this->assertSame('2026-01-01 03:30:00', $w->fresh()->next_run_at->format('Y-m-d H:i:s'));

        $this->artisan('openflow:tick')->assertSuccessful();
        $this->assertSame(0, Execution::count());
        $this->travelTo('2026-01-01 03:31:00');
        $this->artisan('openflow:tick')->assertSuccessful();
        $this->artisan('openflow:tick')->assertSuccessful();

        $this->assertSame(1, Execution::count());
        $this->assertSame('2026-01-02 03:30:00', $w->fresh()->next_run_at->format('Y-m-d H:i:s'));
    }

    public function test_every_template_is_a_structurally_valid_workflow(): void
    {
        $list = $this->getJson('/app-api/templates')->assertOk()->json();
        $this->assertGreaterThanOrEqual(12, count($list));
        foreach ($list as $t) {
            $id = $this->postJson("/app-api/templates/{$t['key']}")->assertCreated()->json('id');
            $definition = $this->getJson("/app-api/workflows/{$id}")->json('definition');
            $errors = $this->postJson('/app-api/workflows/validate', ['definition' => $definition])->json('errors');
            // The only thing left for the user is their own mail server and address.
            foreach ($errors as $error) {
                $this->assertMatchesRegularExpression('/SMTP server|To \(comma/', $error, $t['key']);
            }
        }
    }

    public function test_templates_without_setup_really_run(): void
    {
        foreach (['csv-process', 'json-transform'] as $key) {
            $id = $this->postJson("/app-api/templates/{$key}")->json('id');
            $run = $this->postJson("/app-api/workflows/{$id}/run")->json('execution');
            $this->assertSame('success', Execution::find($run)->status, $key.' '.Execution::find($run)->error);
        }
    }
}
