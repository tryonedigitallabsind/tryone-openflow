<?php

namespace Tests\Feature;

use App\Support\SafeHttp;
use Tests\TestCase;

/** Real outbound HTTPS. Off by default; CI turns it on. */
class NetworkTest extends TestCase
{
    public function test_a_real_https_request_works_with_the_pinned_address(): void
    {
        if (! getenv('OPENFLOW_NETWORK_TESTS')) {
            $this->markTestSkipped('Set OPENFLOW_NETWORK_TESTS=1 to run.');
        }
        SafeHttp::$resolver = null;

        $response = SafeHttp::send('GET', 'https://api.github.com/repos/laravel/laravel');

        $this->assertContains($response['status'], [200, 403, 429]);   // 403/429: shared runner rate limit
        $this->assertIsArray($response['body']);
    }
}
