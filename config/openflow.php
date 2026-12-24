<?php

return [
    // Add your own class implementing App\Engine\NodeProvider here.
    'providers' => [
        App\Engine\Nodes\Triggers::class,
        App\Engine\Nodes\Requests::class,
        App\Engine\Nodes\Logic::class,
        App\Engine\Nodes\Integrations::class,
    ],
    'max_nodes' => (int) env('OPENFLOW_MAX_NODES', 100),
    'max_steps' => (int) env('OPENFLOW_MAX_STEPS', 200),
    'max_seconds' => (int) env('OPENFLOW_MAX_SECONDS', 120),          // one queue job
    'max_data_kb' => (int) env('OPENFLOW_MAX_DATA_KB', 1024),         // output of one node
    'max_delay_seconds' => (int) env('OPENFLOW_MAX_DELAY', 604800),
    'http_timeout' => (int) env('OPENFLOW_HTTP_TIMEOUT', 20),
    'http_max_kb' => (int) env('OPENFLOW_HTTP_MAX_KB', 2048),
    'http_ports' => array_map('intval', explode(',', env('OPENFLOW_HTTP_PORTS', '80,443,8080,8443'))),
    // Hosts that may resolve to private addresses, e.g. "n8n.lan,192.168.1.10". Empty by default.
    'allowed_private_hosts' => array_filter(array_map('trim', explode(',', (string) env('OPENFLOW_ALLOWED_PRIVATE_HOSTS', '')))),
    'registration' => (bool) env('OPENFLOW_ALLOW_REGISTRATION', true),
    'retention_days' => (int) env('OPENFLOW_RETENTION_DAYS', 30),
    'webhook_per_minute' => (int) env('OPENFLOW_WEBHOOK_PER_MINUTE', 60),
];
