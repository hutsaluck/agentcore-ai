<?php

namespace App\Agent\Application;

interface AgentOrchestratorInterface
{
    public function agent(string $name): AgentInterface;

    public function handoff(array $state, string $source, string $target, string $objective): array;

    public function returnResult(array $state, string $source, string $outcome): array;
}
