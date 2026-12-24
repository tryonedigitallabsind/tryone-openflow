<?php

namespace Tests\Feature;

use App\Engine\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomNodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_provider_listed_in_config_adds_a_working_node(): void
    {
        config(['openflow.providers' => [...config('openflow.providers'), \Examples\ReverseTextNode::class]]);
        $this->app->forgetInstance(NodeRegistry::class);
        $this->signUp();

        $run = $this->runFlow($this->flow([['t', 'trigger.manual'], ['r', 'example.reverse', ['text' => 'नमस्ते abc']]], [['t', 'r']]));

        $this->assertSame('success', $run['status']);
        $this->assertStringStartsWith('cba', $run['nodes'][1]['output']['text']);
    }
}
