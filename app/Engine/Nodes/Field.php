<?php

namespace App\Engine\Nodes;

/** Describes one input in the node settings panel. */
class Field
{
    public static function of(string $name, string $label, string $type = 'text', bool $required = false, mixed $default = '', array $options = [], string $help = ''): array
    {
        if ($default === '' && in_array($type, ['keyvalue', 'conditions'], true)) {
            $default = [];
        }

        return compact('name', 'label', 'type', 'required', 'default', 'options', 'help');
    }
}
