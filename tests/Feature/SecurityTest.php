<?php

namespace Tests\Feature;

use App\Engine\NodeException;
use App\Models\Credential;
use App\Models\Execution;
use App\Support\SafeHttp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public static function blockedUrls(): array
    {
        return array_map(fn ($u) => [$u], [
            'http://127.0.0.1/', 'http://localhost.internal/', 'http://10.1.2.3/', 'http://192.168.1.1/', 'http://172.16.0.1/',
            'http://169.254.169.254/latest/meta-data/', 'http://0.0.0.0/', 'http://100.64.0.1/', 'http://[::1]/', 'http://[fd00::1]/',
            'http://[fe80::1]/', 'http://[::ffff:127.0.0.1]/', 'http://2130706433/', 'http://0x7f.0.0.1/', 'http://127.1/',
            'file:///etc/passwd', 'gopher://example.com/', 'ftp://example.com/', 'http://user:pw@example.com/',
            'http://example.com:22/', 'http://db.internal/',
        ]);
    }

    #[DataProvider('blockedUrls')]
    public function test_private_and_odd_addresses_are_blocked(string $url): void
    {
        $this->expectException(NodeException::class);
        SafeHttp::check($url);
    }

    public function test_redirect_to_a_private_address_is_blocked(): void
    {
        Http::fake(['https://public.example.com/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/'])]);
        $this->expectException(NodeException::class);
        SafeHttp::send('GET', 'https://public.example.com/a');
    }

    public function test_credentials_are_dropped_on_a_redirect_to_another_host(): void
    {
        Http::fake([
            'https://a.example.com/*' => Http::response('', 302, ['Location' => 'https://b.example.com/']),
            '*' => Http::response('ok'),
        ]);
        SafeHttp::send('GET', 'https://a.example.com/x', ['Authorization' => 'Bearer s3cret']);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://b.') && ! $r->hasHeader('Authorization'));
    }

    public function test_credentials_are_encrypted_and_never_returned_or_logged(): void
    {
        $this->signUp();
        $id = $this->postJson('/app-api/credentials', ['name' => 'api', 'type' => 'bearer', 'data' => ['token' => 'tok-SECRET-123']])->assertCreated()->json('id');
        $this->assertStringNotContainsString('SECRET', DB::table('credentials')->value('data'));
        $this->assertStringNotContainsString('SECRET', $this->getJson('/app-api/credentials')->getContent());

        Http::fake(fn ($r) => Http::response(['youSent' => $r->header('Authorization')[0]]));
        $w = $this->flow([['t', 'trigger.manual'], ['g', 'http.get', ['url' => 'https://api.example.com/', 'credential' => $id]]], [['t', 'g']]);
        $run = $this->runFlow($w);

        $this->assertSame('success', $run['status']);
        $this->assertStringNotContainsString('SECRET', json_encode($run));
        $this->assertStringNotContainsString('SECRET', (string) json_encode(DB::table('node_executions')->get()));
        $this->assertStringNotContainsString('credential', $this->getJson("/app-api/workflows/{$w->id}/export")->getContent());
    }

    public function test_another_workspace_cannot_see_or_use_anything(): void
    {
        $this->signUp();
        $w = $this->flow([['t', 'trigger.manual']]);
        $run = $this->runFlow($w)['id'];
        $credential = $this->postJson('/app-api/credentials', ['name' => 'api', 'type' => 'bearer', 'data' => ['token' => 'abcd1234']])->json('id');
        $this->postJson('/auth/logout');

        $this->signUp('other@example.com');
        foreach (["workflows/{$w->id}", "executions/{$run}", "workflows/{$w->id}/export", "workflows/{$w->id}/versions"] as $path) {
            $this->getJson("/app-api/{$path}")->assertNotFound();
        }
        $this->postJson("/app-api/workflows/{$w->id}/run")->assertNotFound();
        $this->deleteJson("/app-api/credentials/{$credential}")->assertNotFound();
        $this->assertSame([], $this->getJson('/app-api/workflows')->json());

        // Guessing the credential id in a node does not work either.
        $mine = $this->flow([['t', 'trigger.manual'], ['g', 'http.get', ['url' => 'https://api.example.com/', 'credential' => $credential]]], [['t', 'g']]);
        $this->postJson("/app-api/workflows/{$mine->id}/run")->assertStatus(422);
        $this->assertSame(1, Credential::count());
    }

    public function test_viewers_can_read_but_not_change(): void
    {
        $this->signUp('viewer@example.com');
        $this->postJson('/auth/logout');
        $this->signUp();
        $w = $this->flow([['t', 'trigger.manual']]);
        $this->postJson('/app-api/members', ['email' => 'viewer@example.com', 'role' => 'viewer'])->assertOk();
        $owner = auth()->user()->current_workspace_id;
        $this->postJson('/auth/logout');

        $this->app['auth']->forgetGuards();
        $this->postJson('/auth/login', ['email' => 'viewer@example.com', 'password' => 'a-long-test-password'])->assertOk();
        $this->postJson('/app-api/switch', ['workspace' => $owner])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson("/app-api/workflows/{$w->id}")->assertOk();
        $this->postJson("/app-api/workflows/{$w->id}/run")->assertForbidden();
        $this->deleteJson("/app-api/workflows/{$w->id}")->assertForbidden();
    }

    public function test_signed_out_requests_and_bad_tokens_are_refused(): void
    {
        $this->getJson('/app-api/workflows')->assertUnauthorized();
        $this->getJson('/api/v1/workflows')->assertUnauthorized();
        $this->getJson('/api/v1/workflows', ['Authorization' => 'Bearer of_wrong'])->assertUnauthorized();
    }

    public function test_api_token_works_and_cannot_create_more_tokens(): void
    {
        $this->signUp();
        $token = $this->postJson('/app-api/tokens', ['name' => 'ci'])->assertCreated()->json('token');
        $this->assertNotSame($token, DB::table('api_tokens')->value('token_hash'));
        $this->postJson('/auth/logout');
        $this->app['auth']->forgetGuards();
        $auth = ['Authorization' => "Bearer {$token}"];
        $id = $this->postJson('/api/v1/workflows', ['name' => 'From API'], $auth)->assertCreated()->json('id');
        $this->getJson("/api/v1/workflows/{$id}", $auth)->assertOk();
        $this->postJson('/api/v1/tokens', ['name' => 'x'], $auth)->assertNotFound();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/auth/login', ['email' => 'a@b.com', 'password' => 'wrong'])->assertStatus(422);
        }
        $this->postJson('/auth/login', ['email' => 'a@b.com', 'password' => 'wrong'])->assertStatus(429);
    }
}
