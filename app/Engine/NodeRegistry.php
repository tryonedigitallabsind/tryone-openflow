<?php

namespace App\Engine;

class NodeRegistry
{
    private array $types = [];

    /**
     * @param array{label:string, category:string, fields?:array, ports?:string[], help?:string} $meta
     * @param callable(RunContext): NodeResult $handler
     */
    public function add(string $type, array $meta, callable $handler): void
    {
        $this->types[$type] = ['type' => $type] + $meta + ['fields' => [], 'ports' => ['main'], 'help' => ''] + ['handler' => $handler];
    }

    public function get(string $type): ?array
    {
        return $this->types[$type] ?? null;
    }

    /** Node descriptions for the editor, without the code. */
    public function catalogue(): array
    {
        return array_values(array_map(fn ($t) => array_diff_key($t, ['handler' => 1]), $this->types));
    }
}
