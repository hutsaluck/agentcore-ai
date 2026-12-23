<?php

namespace App\Agent\Domain;

final readonly class Decision
{
    public function __construct(
        public string $tool,
        public \stdClass $arguments,
        public int $tokens = 0,
        public int $costMicros = 0,
        public string $provider = 'mock',
        public int $latencyMs = 0,
    ) {}
}
