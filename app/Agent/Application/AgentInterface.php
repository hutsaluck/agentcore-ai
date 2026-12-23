<?php

namespace App\Agent\Application;

interface AgentInterface
{
    public function name(): string;

    public function permits(string $tool): bool;
}
