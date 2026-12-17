<?php

declare(strict_types=1);

namespace App\Shared\Kernel;

use InvalidArgumentException;

final readonly class Money
{
    public function __construct(
        public int $cents,
        public string $currency = 'USD',
    ) {
        if ($this->cents < 0) {
            throw new InvalidArgumentException('Money amount in cents cannot be negative.');
        }
    }

    public static function fromDollars(float|int|string $amount, string $currency = 'USD'): self
    {
        return new self((int) round(((float) $amount) * 100), strtoupper($currency));
    }

    public static function zero(string $currency = 'USD'): self
    {
        return new self(0, strtoupper($currency));
    }

    public function add(self $other): self
    {
        return new self($this->cents + $other->cents, $this->currency);
    }

    public function subtract(self $other): self
    {
        return new self(max(0, $this->cents - $other->cents), $this->currency);
    }

    public function multiply(int $factor): self
    {
        if ($factor < 0) {
            throw new InvalidArgumentException('Multiplier cannot be negative.');
        }

        return new self($this->cents * $factor, $this->currency);
    }

    public function percentage(float $percent): self
    {
        $calculated = (int) round($this->cents * ($percent / 100.0));

        return new self(max(0, $calculated), $this->currency);
    }

    public function min(self $other): self
    {
        return $this->cents <= $other->cents ? $this : $other;
    }

    public function toDollars(): float
    {
        return round($this->cents / 100, 2);
    }
}
