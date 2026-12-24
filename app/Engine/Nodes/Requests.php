<?php

namespace App\Engine\Nodes;

use App\Engine\NodeException;
use App\Engine\NodeProvider;
use App\Engine\NodeRegistry;
use App\Engine\NodeResult;
use App\Engine\RunContext;
use App\Support\MailSender;
use App\Support\SafeHttp;

class Requests implements NodeProvider
{
    public function register(NodeRegistry $r): void
    {
        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $fields = [
                Field::of('url', 'URL', 'text', true),
                Field::of('headers', 'Headers', 'keyvalue'),
                Field::of('query', 'Query parameters', 'keyvalue'),
            ];
            if (! in_array($method, ['GET', 'DELETE'], true)) {
                $fields[] = Field::of('body', 'Body (JSON or text)', 'textarea');
            }
            array_push($fields,
                Field::of('credential', 'Authentication', 'credential', options: ['bearer', 'basic', 'header']),
                Field::of('timeout', 'Timeout (seconds)', 'number', default: 20),
                Field::of('failOnError', 'Fail on a 4xx or 5xx answer', 'checkbox', default: true));
            $r->add('http.'.strtolower($method), ['label' => "HTTP {$method}", 'category' => 'Actions', 'fields' => $fields],
                fn (RunContext $c) => $this->request($method, $c));
        }

        $r->add('email.send', ['label' => 'Send email (SMTP)', 'category' => 'Integrations', 'fields' => [
            Field::of('credential', 'SMTP server', 'credential', true, options: ['smtp']),
            Field::of('to', 'To (comma separated)', 'text', true),
            Field::of('subject', 'Subject', 'text', true),
            Field::of('body', 'Message', 'textarea', true),
        ]], function (RunContext $c) {
            $smtp = $c->credential('credential', 'smtp') ?? throw new NodeException('Choose an SMTP server.', false);
            $to = array_values(array_filter(array_map('trim', explode(',', $c->string('to')))));
            if (! $to || count($to) > 20 || array_filter($to, fn ($a) => ! filter_var($a, FILTER_VALIDATE_EMAIL))) {
                throw new NodeException('Enter up to 20 valid email addresses.', false);
            }
            app(MailSender::class)->send($smtp, $to, $c->string('subject'), $c->string('body'));

            return new NodeResult(['sent' => count($to)]);
        });

        $r->add('webhook.response', ['label' => 'Webhook response', 'category' => 'Actions', 'fields' => [
            Field::of('status', 'Status code', 'number', true, 200),
            Field::of('body', 'Response (JSON or text)', 'textarea', default: '{"ok": true}'),
        ], 'help' => 'The caller waits for this answer.'], function (RunContext $c) {
            $status = (int) $c->get('status', 200);
            if ($status < 200 || $status > 599) {
                throw new NodeException('Use a status code from 200 to 599.', false);
            }
            $raw = $c->config['body'] ?? '';
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            $c->response = ['status' => $status,
                'body' => $decoded !== null ? \App\Engine\Template::resolve($decoded, $c->data) : $c->string('body')];

            return new NodeResult($c->response);
        });
    }

    private function request(string $method, RunContext $c): NodeResult
    {
        $pairs = fn (string $name) => collect((array) $c->get($name, []))
            ->filter(fn ($p) => is_array($p) && ($p['key'] ?? '') !== '')
            ->mapWithKeys(fn ($p) => [(string) $p['key'] => \App\Engine\Template::text($p['value'] ?? '')])->all();
        $headers = $pairs('headers');
        if ($auth = $c->credential()) {
            match ($auth['type']) {
                'bearer' => $headers['Authorization'] = 'Bearer '.$auth['token'],
                'basic' => $headers['Authorization'] = 'Basic '.base64_encode($auth['username'].':'.$auth['password']),
                'header' => $headers[$auth['header']] = $auth['value'],
                default => throw new NodeException('That credential type cannot be used for HTTP.', false),
            };
        }
        $body = $c->config['body'] ?? '';
        if (is_string($body) && is_array($decoded = json_decode($body, true))) {
            $body = \App\Engine\Template::resolve($decoded, $c->data);   // placeholders stay correctly quoted
        } else {
            $body = $c->string('body') === '' ? null : $c->string('body');
        }
        $result = SafeHttp::send($method, $c->string('url'), $headers, $pairs('query'), $body, (int) $c->get('timeout', 20));
        if (! $result['ok'] && ($c->config['failOnError'] ?? true)) {
            // Server errors and "too many requests" are worth another try; other client errors are not.
            throw new NodeException("The server answered {$result['status']}.", $result['status'] >= 500 || $result['status'] === 429);
        }

        return new NodeResult($result);
    }
}
