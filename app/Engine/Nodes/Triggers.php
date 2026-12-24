<?php

namespace App\Engine\Nodes;

use App\Engine\NodeProvider;
use App\Engine\NodeRegistry;
use App\Engine\NodeResult;
use App\Engine\RunContext;

class Triggers implements NodeProvider
{
    public function register(NodeRegistry $r): void
    {
        $pass = fn (RunContext $c) => new NodeResult($c->data['trigger']);
        $add = fn (string $type, string $label, array $fields = [], string $help = '') => $r->add(
            $type, ['label' => $label, 'category' => 'Triggers', 'fields' => $fields, 'help' => $help], $pass);

        $add('trigger.manual', 'Manual', help: 'Runs when you press Run.');
        $add('trigger.webhook', 'Incoming webhook', [
            Field::of('method', 'Method', 'select', true, 'POST', ['POST', 'GET', 'PUT', 'PATCH', 'DELETE']),
            Field::of('auth', 'Authentication', 'select', true, 'none', ['none', 'token', 'basic', 'hmac'], 'token: X-Webhook-Token header. hmac: X-Signature = SHA-256 of the body.'),
            Field::of('required', 'Required body fields (comma separated)'),
        ], 'The URL appears once the workflow is active. For token, basic (user name openflow) or hmac, press "New URL and secret" to see the secret.');
        $add('trigger.schedule', 'Schedule', [
            Field::of('cron', 'Cron expression', 'text', true, '0 9 * * *', help: 'minute hour day month weekday'),
            Field::of('timezone', 'Time zone', 'text', true, 'Asia/Kolkata'),
        ]);
        $add('trigger.interval', 'Every N minutes', [Field::of('minutes', 'Minutes', 'number', true, 15)]);
        $add('trigger.event', 'Application event', [
            Field::of('event', 'Event name', 'text', true, 'execution.failed', help: 'execution.failed, execution.succeeded, workflow.activated, or a name sent by an Emit event node.'),
        ]);
        $add('trigger.database', 'New data store record', [Field::of('collection', 'Collection', 'text', true, 'leads')]);
    }
}
