<?php

namespace App\Agent\Domain;

final readonly class ToolResult
{
    public function __construct(
        public array $state,
        public array $data = [],
        public array $fields = [],
        public bool $continue = true,
        public string $outcome = 'applied',
    ) {}
}
