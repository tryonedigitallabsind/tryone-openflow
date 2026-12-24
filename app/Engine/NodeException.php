<?php

namespace App\Engine;

/** The message is safe to store and show: it never carries a secret. */
class NodeException extends \RuntimeException
{
    public function __construct(string $message, public bool $retryable = true)
    {
        parent::__construct($message);
    }
}
