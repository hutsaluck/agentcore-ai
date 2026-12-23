<?php

namespace App\Agent\Application;

interface ToolRegistryInterface
{
    public function get(string $name): ?ToolInterface;

    public function forAgent(AgentInterface $agent): array;
}
