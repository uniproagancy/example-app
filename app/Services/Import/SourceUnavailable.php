<?php

namespace App\Services\Import;

use RuntimeException;

class SourceUnavailable extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null)
    {
        parent::__construct($message, $status ?? 0);
    }
}
