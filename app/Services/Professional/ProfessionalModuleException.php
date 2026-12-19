<?php

namespace App\Services\Professional;

use RuntimeException;

class ProfessionalModuleException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }
}
