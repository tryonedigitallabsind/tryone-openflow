<?php

namespace App\Engine;

/** Implement this and list the class in config/openflow.php to add node types. */
interface NodeProvider
{
    public function register(NodeRegistry $registry): void;
}
