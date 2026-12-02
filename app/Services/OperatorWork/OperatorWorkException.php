<?php

namespace App\Services\OperatorWork;

use RuntimeException;

/** Poslovna greška evidencije rada; poruka je sigurna za prikaz korisniku. */
class OperatorWorkException extends RuntimeException
{
    public function __construct(string $message, private int $status = 422, private string $reason = 'invalid', private array $context = [])
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function context(): array
    {
        return $this->context;
    }
}
