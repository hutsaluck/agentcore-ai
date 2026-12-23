<?php

namespace App\Agent\Application;

use App\Agent\Domain\Decision;
use App\Agent\Domain\ToolResult;

interface ToolExecutorInterface
{
    public function execute(object $case, Decision $decision, string $workId): ToolResult;
}
