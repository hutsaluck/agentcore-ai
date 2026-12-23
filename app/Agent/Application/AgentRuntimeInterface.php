<?php

namespace App\Agent\Application;

interface AgentRuntimeInterface
{
    public function tick(string $workId): void;
}
