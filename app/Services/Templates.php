<?php

namespace App\Services;

/** Ready-made starting points. Nodes are written as [id, type, name, config, extra]. */
class Templates
{
    private static function graph(array $nodes, array $edges): array
    {
        $out = [];
        foreach ($nodes as $i => [$id, $type, $name, $config]) {
            $out[] = ['id' => $id, 'type' => $type, 'name' => $name, 'config' => $config,
                'position' => ['x' => 40 + $i * 260, 'y' => 120 + ($i % 2) * 60]] + ($nodes[$i][4] ?? []);
        }

        return ['version' => 1, 'nodes' => $out, 'edges' => array_map(
            fn ($e) => ['from' => $e[0], 'to' => $e[1], 'port' => $e[2] ?? 'main'], $edges)];
    }

    private static function chain(array $nodes): array
    {
        $edges = [];
        for ($i = 1; $i < count($nodes); $i++) {
            $edges[] = [$nodes[$i - 1][0], $nodes[$i][0]];
        }

        return self::graph($nodes, $edges);
    }

    public static function all(): array
    {
        $rule = fn ($left, $op, $right = '') => ['left' => $left, 'operator' => $op, 'right' => $right];
        $mail = fn (string $subject, string $body) => ['credential' => '', 'to' => '', 'subject' => $subject, 'body' => $body];
        $hook = fn (string $required = '') => ['method' => 'POST', 'auth' => 'none', 'required' => $required];
        $get = fn (string $url, bool $fail = true) => ['url' => $url, 'failOnError' => $fail, 'timeout' => 20];
        $daily = ['cron' => '0 9 * * *', 'timezone' => 'Asia/Kolkata'];
        $t = fn (string $key, string $name, string $category, string $description, string $setup, array $definition) => compact('key', 'name', 'category', 'description', 'setup', 'definition');

        return [
            $t('webhook-email', 'Webhook to Email Notification', 'Notifications', 'Email yourself whatever is posted to a webhook.', 'Choose an SMTP server and a recipient.',
                self::chain([['hook', 'trigger.webhook', 'Webhook', $hook()], ['mail', 'email.send', 'Send email', $mail('New webhook call', "{{ input.body }}")]])),
            $t('health-check', 'Scheduled Website Health Check', 'Monitoring', 'Check a page every 15 minutes and email when it does not answer 200.', 'Set your URL, SMTP server and recipient.',
                self::graph([['every', 'trigger.interval', 'Every 15 minutes', ['minutes' => 15]], ['get', 'http.get', 'Check page', $get('https://example.com/', false)],
                    ['bad', 'logic.if', 'Not 200?', ['rules' => [$rule('{{ input.status }}', 'not_equals', '200')], 'combine' => 'and']],
                    ['mail', 'email.send', 'Alert', $mail('Website problem', 'Status: {{ input.status }}')]],
                    [['every', 'get'], ['get', 'bad'], ['bad', 'mail', 'true']])),
            $t('api-transform', 'API Data Fetch and Transform', 'Data', 'Fetch JSON from an API and reshape it.', 'Change the URL and the output shape.',
                self::chain([['start', 'trigger.manual', 'Run', []], ['get', 'http.get', 'Fetch', $get('https://api.github.com/repos/laravel/laravel')],
                    ['shape', 'data.json_transform', 'Reshape', ['template' => '{"name": "{{ input.body.full_name }}", "stars": "{{ input.body.stargazers_count }}"}']]])),
            $t('csv-process', 'CSV Data Processing', 'Data', 'Read CSV, keep rows above a value and write a new file.', 'Runs as it is. Replace the sample text with your data.',
                self::chain([['start', 'trigger.manual', 'Run', []], ['parse', 'data.csv_parse', 'Read CSV', ['text' => "name,amount\nAsha,1200\nBikash,450\nChoden,3000"]],
                    ['big', 'logic.filter', 'Over 1000', ['items' => '{{ input.items }}', 'rules' => [$rule('{{ item.amount }}', 'greater', '1000')], 'combine' => 'and']],
                    ['csv', 'data.csv_generate', 'New CSV', ['items' => '{{ input.items }}']], ['save', 'file.write', 'Save file', ['file' => 'large-orders.csv', 'content' => '{{ input.csv }}']]])),
            $t('form-notify', 'Form Submission Notification', 'Notifications', 'Store a website form, email the team and answer the visitor.', 'Choose an SMTP server and recipient.',
                self::chain([['hook', 'trigger.webhook', 'Form post', $hook('name,email')], ['save', 'store.save', 'Keep it', ['collection' => 'enquiries', 'data' => '{{ input.body }}']],
                    ['mail', 'email.send', 'Tell the team', $mail('New enquiry from {{ trigger.body.name }}', '{{ trigger.body }}')],
                    ['reply', 'webhook.response', 'Thank you', ['status' => 200, 'body' => '{"message": "Thank you, {{ trigger.body.name }}"}']]])),
            $t('data-backup', 'Scheduled Data Backup', 'Operations', 'Save a data store collection to a CSV file every day.', 'Set the collection name.',
                self::chain([['daily', 'trigger.schedule', 'Every day', ['cron' => '0 2 * * *', 'timezone' => 'Asia/Kolkata']], ['read', 'store.query', 'Read records', ['collection' => 'enquiries', 'limit' => 1000]],
                    ['csv', 'data.csv_generate', 'Make CSV', ['items' => '{{ input.items }}']], ['save', 'file.write', 'Write backup', ['file' => 'backup.csv', 'content' => '{{ input.csv }}']]])),
            $t('status-monitor', 'Website Status Monitoring', 'Monitoring', 'Record an incident whenever a site cannot be reached.', 'Set your URL.',
                self::graph([['every', 'trigger.interval', 'Every 5 minutes', ['minutes' => 5]],
                    ['get', 'http.get', 'Call site', $get('https://example.com/'), ['onError' => 'branch', 'retries' => 2]],
                    ['log', 'store.save', 'Record incident', ['collection' => 'incidents', 'data' => '{{ input }}']]],
                    [['every', 'get'], ['get', 'log', 'error']])),
            $t('json-transform', 'JSON Data Transformation', 'Data', 'Parse JSON text, map a list and build a summary.', 'Runs as it is.',
                self::chain([['start', 'trigger.manual', 'Run', []], ['parse', 'data.json_parse', 'Parse', ['text' => '{"orders":[{"id":1,"total":250},{"id":2,"total":900}]}']],
                    ['map', 'data.map', 'Rename fields', ['items' => '{{ input.data.orders }}', 'mapping' => [['key' => 'order', 'value' => '{{ item.id }}'], ['key' => 'rupees', 'value' => '{{ item.total }}']]]],
                    ['out', 'data.json_transform', 'Summary', ['template' => '{"count": "{{ input.count }}", "orders": "{{ input.items }}"}']]])),
            $t('conditional-notify', 'Conditional Notification', 'Notifications', 'Email only for large orders; store the rest.', 'Choose an SMTP server and recipient.',
                self::graph([['hook', 'trigger.webhook', 'Order posted', $hook('amount')],
                    ['check', 'logic.if', 'Over 5000?', ['rules' => [$rule('{{ trigger.body.amount }}', 'greater', '5000')], 'combine' => 'and']],
                    ['mail', 'email.send', 'Large order', $mail('Large order', 'Amount: {{ trigger.body.amount }}')],
                    ['save', 'store.save', 'Store order', ['collection' => 'orders', 'data' => '{{ trigger.body }}']]],
                    [['hook', 'check'], ['check', 'mail', 'true'], ['check', 'save', 'false']])),
            $t('daily-report', 'Daily Report Generation', 'Operations', 'Count stored records each morning and write a report.', 'Set the collection. Add an email node if you want it mailed.',
                self::chain([['daily', 'trigger.schedule', '9 AM', $daily], ['read', 'store.query', 'Read', ['collection' => 'orders', 'limit' => 1000]],
                    ['today', 'data.date', 'Today', ['date' => '', 'format' => 'd M Y', 'timezone' => 'Asia/Kolkata', 'add' => '']],
                    ['text', 'data.text', 'Write text', ['text' => 'Report for {{ input.date }}: {{ nodes.read.count }} records.', 'change' => 'none']],
                    ['save', 'file.write', 'Save report', ['file' => 'daily-report.txt', 'content' => "{{ input.text }}\n", 'append' => true]]])),
            $t('webhook-logger', 'Incoming Webhook Logger', 'Developer', 'Keep every call to a webhook in the data store.', 'Runs as it is. Activate and post to the URL.',
                self::chain([['hook', 'trigger.webhook', 'Webhook', $hook()], ['save', 'store.save', 'Log it', ['collection' => 'webhook_log', 'data' => '{{ input }}']],
                    ['reply', 'webhook.response', 'OK', ['status' => 200, 'body' => '{"logged": "{{ input.id }}"}']]])),
            $t('multi-http', 'Multi-step HTTP Automation', 'Developer', 'Read from one API and send the result to another, with retries.', 'Set both URLs.',
                self::chain([['start', 'trigger.manual', 'Run', []],
                    ['get', 'http.get', 'Read', $get('https://api.github.com/repos/laravel/laravel'), ['retries' => 3, 'retryDelay' => 30]],
                    ['post', 'http.post', 'Send', ['url' => 'https://example.com/receive', 'body' => '{"name": "{{ nodes.get.body.full_name }}"}', 'failOnError' => true, 'timeout' => 20], ['retries' => 3, 'retryDelay' => 30]],
                    ['note', 'data.set_variable', 'Remember status', ['name' => 'status', 'value' => '{{ input.status }}']]])),
        ];
    }
}
