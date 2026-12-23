<?php

namespace App\Agent\Application;

interface PolicyEngineInterface
{
    public function permits(object $case, ToolInterface $tool, array $arguments): bool;
}
