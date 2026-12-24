<?php

namespace App\Engine;

class NodeResult
{
    /** @param string[] $ports output ports that become active */
    public function __construct(
        public mixed $output = [],
        public array $ports = ['main'],
        public int $waitSeconds = 0,
        public bool $stop = false,
    ) {}
}
