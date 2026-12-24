<?php

namespace App\Http\Controllers;

use App\Engine\Definition;
use App\Models\WebhookLog;
use App\Models\Workflow;
use App\Services\Dispatcher;
use Illuminate\Http\Request;

/** Public webhook address: /hooks/{token} */
class HookController extends Controller
{
    public function __invoke(Request $request, string $token, Dispatcher $dispatcher)
    {
        $workflow = strlen($token) === 40 ? Workflow::where('webhook_token', $token)->where('status', 'active')->first() : null;
        $node = $workflow ? Definition::trigger($workflow->definition) : null;
        if (! $node || $node['type'] !== 'trigger.webhook') {
            return response()->json(['message' => 'Not found.'], 404);
        }
        $reply = function (int $status, mixed $body, string $note) use ($workflow, $request) {
            WebhookLog::create(['workflow_id' => $workflow->id, 'method' => $request->method(), 'ip' => (string) $request->ip(),
                'status' => $status, 'message' => mb_substr($note, 0, 200), 'created_at' => now()]);

            return response()->json($body, $status);
        };
        $error = fn (int $status, string $message) => $reply($status, ['message' => $message], $message);

        $config = $node['config'];
        if ($request->method() !== ($config['method'] ?? 'POST')) {
            return $error(405, 'Method not allowed.');
        }
        $raw = $request->getContent();
        if (strlen($raw) > 256 * 1024) {
            return $error(413, 'The payload is too large.');
        }
        $secret = (string) $workflow->webhook_secret;
        $ok = match ($config['auth'] ?? 'none') {
            'none' => true,
            'token' => hash_equals($secret, (string) $request->header('X-Webhook-Token')),
            'basic' => $request->getUser() === 'openflow' && hash_equals($secret, (string) $request->getPassword()),
            'hmac' => hash_equals(hash_hmac('sha256', $raw, $secret), preg_replace('/^sha256=/', '', (string) $request->header('X-Signature'))),
            default => false,
        };
        if (! $ok) {
            return $error(401, 'Authentication failed.');
        }
        $body = null;
        if ($raw !== '') {
            if ($request->isJson()) {
                $body = json_decode($raw, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    return $error(400, 'The body is not valid JSON.');
                }
            } else {
                $body = $request->post() ?: mb_convert_encoding($raw, 'UTF-8', 'UTF-8');
            }
        }
        $missing = array_filter(array_map('trim', explode(',', (string) ($config['required'] ?? ''))),
            fn ($f) => $f !== '' && data_get($body, $f) === null);
        if ($missing) {
            return $error(422, 'Missing fields: '.implode(', ', $missing));
        }
        $input = ['method' => $request->method(), 'body' => $body, 'query' => $request->query(),
            'headers' => \App\Engine\Redactor::clean(array_map(fn ($h) => $h[0] ?? '', $request->headers->all()))];
        $key = $request->header('Idempotency-Key');
        $sync = in_array('webhook.response', array_column($workflow->definition['nodes'], 'type'), true);
        $run = $dispatcher->start($workflow, 'webhook', $input, $key ? 'hook:'.substr($key, 0, 80) : null, sync: $sync);
        $run->refresh();
        if ($sync && ($response = $run->state['response'] ?? null)) {
            return $reply($response['status'], $response['body'], "Answered by execution {$run->id}");
        }
        if ($sync && $run->status === 'failed') {
            return $reply(500, ['message' => 'The workflow failed.', 'execution' => $run->id], "Execution {$run->id} failed");
        }

        return $reply(202, ['execution' => $run->id, 'status' => $run->status], "Started execution {$run->id}");
    }
}
