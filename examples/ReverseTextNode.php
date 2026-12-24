<?php

namespace Examples;

use App\Engine\NodeProvider;
use App\Engine\NodeRegistry;
use App\Engine\NodeResult;
use App\Engine\Nodes\Field;
use App\Engine\RunContext;

/** Example custom node. See docs/CUSTOM_NODES.md. */
class ReverseTextNode implements NodeProvider
{
    public function register(NodeRegistry $registry): void
    {
        $registry->add('example.reverse', [
            'label' => 'Reverse text',
            'category' => 'Utilities',
            'fields' => [Field::of('text', 'Text', 'text', true)],
        ], function (RunContext $context) {
            preg_match_all('/./us', $context->string('text'), $letters);

            return new NodeResult(['text' => implode('', array_reverse($letters[0]))]);
        });
    }
}
