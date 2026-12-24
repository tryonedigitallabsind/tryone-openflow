<?php

namespace App\Engine;

/**
 * {{ path.to.value }} substitution. Paths only: there is no expression language and nothing is
 * ever evaluated as code.
 */
class Template
{
    private const PATTERN = '/\{\{\s*([A-Za-z0-9_\-\.]+)\s*\}\}/';

    public static function resolve(mixed $value, array $context): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($v) => self::resolve($v, $context), $value);
        }
        if (! is_string($value)) {
            return $value;
        }
        // A value that is exactly one placeholder keeps its type (number, list, object).
        if (preg_match('/^\{\{\s*([A-Za-z0-9_\-\.]+)\s*\}\}$/', $value, $m)) {
            return data_get($context, $m[1]);
        }

        return preg_replace_callback(self::PATTERN, fn ($m) => self::text(data_get($context, $m[1])), $value);
    }

    public static function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            default => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }
}
