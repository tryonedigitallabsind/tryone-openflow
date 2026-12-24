<?php

namespace App\Engine;

use App\Models\Credential;

/** What a node sees while it runs. */
class RunContext
{
    public array $vars = [];

    public ?array $response = null;   // set by the Webhook response node

    public array $secrets = [];       // values to hide in stored snapshots

    public function __construct(
        public readonly int $workspaceId,
        public readonly int $workflowId,
        public readonly int $depth,
        public array $config,
        public array $data,
    ) {}

    /** A config value with {{ placeholders }} filled in. */
    public function get(string $name, mixed $default = null): mixed
    {
        $value = $this->config[$name] ?? $default;

        return Template::resolve($value, $this->data);
    }

    public function string(string $name, string $default = ''): string
    {
        return Template::text($this->get($name, $default));
    }

    /** A list from a placeholder, a list, or a JSON string. */
    public function items(string $name): array
    {
        $value = $this->get($name);
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        if (! is_array($value) || ! array_is_list($value)) {
            throw new NodeException('"'.$name.'" must be a list.', retryable: false);
        }

        return $value;
    }

    public function credential(string $name = 'credential', ?string $type = null): ?array
    {
        $id = $this->config[$name] ?? null;
        if (! $id) {
            return null;
        }
        // Scoped to the workspace: an id from another workspace is simply not found.
        $credential = Credential::where('workspace_id', $this->workspaceId)->find($id);
        if (! $credential || ($type && $credential->type !== $type)) {
            throw new NodeException('The selected credential was not found.', retryable: false);
        }
        foreach (['token', 'password', 'value'] as $key) {
            if (! empty($credential->data[$key])) {
                $this->secrets[] = $credential->data[$key];
            }
        }
        if ($credential->type === 'basic') {
            $this->secrets[] = base64_encode(($credential->data['username'] ?? '').':'.($credential->data['password'] ?? ''));
        }

        return ['type' => $credential->type] + $credential->data;
    }
}
