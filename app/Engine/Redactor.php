<?php

namespace App\Engine;

/** Removes credential values and well-known secret fields before anything is stored. */
class Redactor
{
    private const KEYS = '/^(authorization|proxy-authorization|cookie|set-cookie|password|passwd|secret|client_secret|api[_-]?key|x-api-key|access_token|refresh_token|x-webhook-token|x-signature)$/i';

    public static function clean(mixed $value, array $secrets = []): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = is_string($k) && preg_match(self::KEYS, $k) && $v !== '' && $v !== null
                    ? '[hidden]' : self::clean($v, $secrets);
            }

            return $out;
        }
        if (is_string($value)) {
            foreach ($secrets as $secret) {
                if (strlen($secret) >= 4) {
                    $value = str_replace($secret, '[hidden]', $value);
                }
            }
        }

        return $value;
    }

    /** Keeps stored snapshots small. */
    public static function snapshot(mixed $value, array $secrets = []): array
    {
        $clean = self::clean($value, $secrets);
        $json = json_encode($clean, JSON_INVALID_UTF8_SUBSTITUTE);
        if (strlen((string) $json) > 64 * 1024) {
            return ['truncated' => true, 'preview' => mb_strcut($json, 0, 4000)];
        }

        return is_array($clean) ? $clean : ['value' => $clean];
    }
}
