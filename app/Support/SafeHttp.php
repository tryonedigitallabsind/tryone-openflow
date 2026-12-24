<?php

namespace App\Support;

use App\Engine\NodeException;
use Illuminate\Support\Facades\Http;

/**
 * Every outbound request goes through here. The host is resolved first, every address must be
 * public, the connection is pinned to the checked address (against DNS rebinding) and redirects
 * are followed by hand so that each hop is checked again.
 */
class SafeHttp
{
    /** @var callable(string): string[] replaceable in tests */
    public static $resolver = null;

    private const BLOCKED = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
    ];

    public static function isPublic(string $ip): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        if (strlen($bin) === 4) {
            $value = ip2long($ip);
            foreach (self::BLOCKED as $range) {
                [$net, $bits] = explode('/', $range);
                $mask = -1 << (32 - (int) $bits);
                if (($value & $mask) === (ip2long($net) & $mask)) {
                    return false;
                }
            }

            return true;
        }
        // IPv6: only global unicast (2000::/3), and none of the ranges that wrap IPv4 or are special.
        if ((ord($bin[0]) & 0xE0) !== 0x20) {
            return false;
        }
        $hex = bin2hex($bin);

        // Teredo, documentation and 6to4 can all point somewhere internal.
        return ! str_starts_with($hex, '20010000') && ! str_starts_with($hex, '20010db8') && ! str_starts_with($hex, '2002');
    }

    /** Returns [host, port, address to connect to] or throws. */
    public static function check(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        if (! $parts || ! in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            throw new NodeException('Only http and https URLs are allowed.', retryable: false);
        }
        if (isset($parts['user']) || isset($parts['pass']) || preg_match('/[\s\\\\]/', $url)) {
            throw new NodeException('The URL contains characters that are not allowed.', retryable: false);
        }
        $host = strtolower(rtrim(trim($parts['host'], '[]'), '.'));
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $trusted = in_array($host, array_map('strtolower', config('openflow.allowed_private_hosts')), true);
        if (! $trusted && ! in_array($port, config('openflow.http_ports'), true)) {
            throw new NodeException("Port {$port} is not allowed.", retryable: false);
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $addresses = [$host];
        } elseif (preg_match('/^(0x[0-9a-f]+|[0-9]+)(\.(0x[0-9a-f]+|[0-9]+))*$/', $host)) {
            throw new NodeException('Numeric host names are not allowed.', retryable: false);
        } else {
            $addresses = self::resolve($host);
        }
        if (! $addresses) {
            throw new NodeException("Could not resolve {$host}.");
        }
        if (! $trusted) {
            foreach ($addresses as $ip) {
                if (! self::isPublic($ip)) {
                    throw new NodeException("Blocked: {$host} points to a private or reserved address.", retryable: false);
                }
            }
        }

        return [$host, $port, $addresses[0]];
    }

    private static function resolve(string $host): array
    {
        if (self::$resolver) {
            return (self::$resolver)($host);
        }
        $ips = [];
        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
            $ips[] = $record['ip'] ?? $record['ipv6'];
        }

        return $ips ?: (gethostbynamel($host) ?: []);
    }

    /** @return array{status:int, ok:bool, headers:array, body:mixed} */
    public static function send(string $method, string $url, array $headers = [], array $query = [], mixed $body = null, ?int $timeout = null): array
    {
        $timeout = max(1, min($timeout ?: config('openflow.http_timeout'), config('openflow.http_timeout')));
        $limit = config('openflow.http_max_kb') * 1024;
        if ($query) {
            $url .= (str_contains($url, '?') ? '&' : '?').http_build_query($query);
        }
        $origin = null;
        for ($hop = 0; $hop <= 3; $hop++) {
            [$host, $port, $ip] = self::check($url);
            $here = parse_url($url, PHP_URL_SCHEME).'://'.$host.':'.$port;
            if ($origin !== null && $origin !== $here) {
                $headers = []; // credentials and custom headers never follow a redirect elsewhere
            }
            $origin = $here;
            $pin = str_contains($ip, ':') ? "[{$ip}]" : $ip;
            $request = Http::withHeaders($headers + ['User-Agent' => 'TRYONE-OpenFlow/1.0'])
                ->timeout($timeout)->connectTimeout(min(10, $timeout))
                ->withOptions(['allow_redirects' => false, 'curl' => [
                    CURLOPT_RESOLVE => ["{$host}:{$port}:{$pin}"],
                    CURLOPT_PROXY => '',
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                    CURLOPT_NOPROGRESS => false,
                    CURLOPT_PROGRESSFUNCTION => fn ($ch, $total, $got) => $got > $limit ? 1 : 0,
                ]]);
            if ($body !== null && ! in_array($method, ['GET', 'DELETE'], true)) {
                if (is_string($body)) {
                    $type = $headers['Content-Type'] ?? $headers['content-type'] ?? 'text/plain';
                    $request = $request->withBody($body, $type);
                }
            }
            try {
                $options = is_array($body) && $method !== 'GET' ? ['json' => $body] : [];
                $response = $request->send($method, $url, $options);
            } catch (\Throwable $e) {
                // The library's message can contain the full URL, which may hold a key.
                throw new NodeException("The request to {$host} failed or timed out.");
            }
            if (in_array($response->status(), [301, 302, 303, 307, 308], true) && $response->header('Location')) {
                $next = (string) \GuzzleHttp\Psr7\UriResolver::resolve(
                    new \GuzzleHttp\Psr7\Uri($url), new \GuzzleHttp\Psr7\Uri($response->header('Location')));
                if ($response->status() === 303 || (in_array($response->status(), [301, 302], true) && $method === 'POST')) {
                    [$method, $body] = ['GET', null];
                }
                $url = $next;

                continue;
            }
            $text = $response->body();
            if (strlen($text) > $limit) {
                throw new NodeException('The response is larger than the limit.', retryable: false);
            }
            $json = str_contains((string) $response->header('Content-Type'), 'json') ? json_decode($text, true) : null;

            return [
                'status' => $response->status(),
                'ok' => $response->successful(),
                'headers' => array_map(fn ($v) => implode(', ', (array) $v), array_diff_key(
                    array_change_key_case($response->headers()), ['set-cookie' => 1])),
                'body' => $json ?? mb_convert_encoding($text, 'UTF-8', 'UTF-8'),
            ];
        }
        throw new NodeException('Too many redirects.', retryable: false);
    }
}
