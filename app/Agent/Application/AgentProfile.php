<?php

namespace App\Agent\Application;

final readonly class AgentProfile implements AgentInterface
{
    public function __construct(private string $id, private array $allowed) {}

    public function name(): string
    {
        return $this->id;
    }

    public function permits(string $tool): bool
    {
        return in_array($tool, $this->allowed, true);
    }
}
