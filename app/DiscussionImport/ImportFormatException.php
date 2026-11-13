<?php

namespace App\DiscussionImport;

use RuntimeException;

final class ImportFormatException extends RuntimeException
{
    public function __construct(public readonly string $safeCode, public readonly ?int $unitIndex = null, ?\Throwable $previous = null)
    {
        parent::__construct($safeCode, 0, $previous);
    }
}
