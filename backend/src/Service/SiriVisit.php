<?php

declare(strict_types=1);

namespace App\Service;

final readonly class SiriVisit
{
    public function __construct(
        public string $lineCode,
        public string $stopCode,
        public ?string $tripRef,
        public int $aimedAt,
        public ?int $expectedAt,
        public bool $cancelled = false,
        public ?int $stopSequence = null,
        public ?string $destination = null,
        public ?string $mission = null,
        public bool $hasAimedTime = true,
    ) {
    }

    public function atStop(string $stopCode): self
    {
        return new self(
            $this->lineCode,
            $stopCode,
            $this->tripRef,
            $this->aimedAt,
            $this->expectedAt,
            $this->cancelled,
            $this->stopSequence,
            $this->destination,
            $this->mission,
            $this->hasAimedTime,
        );
    }
}
