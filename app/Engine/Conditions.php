<?php

namespace App\Engine;

class Conditions
{
    public const OPERATORS = ['equals', 'not_equals', 'contains', 'not_contains', 'greater', 'greater_or_equal',
        'less', 'less_or_equal', 'starts_with', 'ends_with', 'is_empty', 'is_not_empty'];

    /** @param array<array{left:mixed, operator:string, right?:mixed}> $rules */
    public static function passes(array $rules, string $combine, array $context): bool
    {
        if (! $rules) {
            throw new NodeException('Add at least one condition.', retryable: false);
        }
        foreach ($rules as $rule) {
            $ok = self::compare(
                Template::resolve($rule['left'] ?? null, $context),
                (string) ($rule['operator'] ?? 'equals'),
                Template::resolve($rule['right'] ?? null, $context));
            if ($combine === 'or' && $ok) {
                return true;
            }
            if ($combine !== 'or' && ! $ok) {
                return false;
            }
        }

        return $combine !== 'or';
    }

    public static function compare(mixed $left, string $operator, mixed $right): bool
    {
        $numbers = is_numeric($left) && is_numeric($right);
        $a = Template::text($left);
        $b = Template::text($right);
        $empty = $left === null || $left === '' || $left === [];

        return match ($operator) {
            'equals' => $numbers ? (float) $left === (float) $right : $a === $b,
            'not_equals' => $numbers ? (float) $left !== (float) $right : $a !== $b,
            'contains' => is_array($left) ? in_array($right, $left) : ($b !== '' && str_contains($a, $b)),
            'not_contains' => is_array($left) ? ! in_array($right, $left) : ! ($b !== '' && str_contains($a, $b)),
            'greater' => $numbers && $left > $right,
            'greater_or_equal' => $numbers && $left >= $right,
            'less' => $numbers && $left < $right,
            'less_or_equal' => $numbers && $left <= $right,
            'starts_with' => $b !== '' && str_starts_with($a, $b),
            'ends_with' => $b !== '' && str_ends_with($a, $b),
            'is_empty' => $empty,
            'is_not_empty' => ! $empty,
            default => throw new NodeException("Unknown operator {$operator}.", retryable: false),
        };
    }
}
