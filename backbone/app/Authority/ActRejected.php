<?php

namespace App\Authority;

use RuntimeException;

/**
 * An act that the institution's rules do not allow, with the reason.
 */
class ActRejected extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason = 'rejected')
    {
        parent::__construct($message);
    }
}
