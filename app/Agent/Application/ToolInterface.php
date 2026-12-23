<?php

namespace App\Agent\Application;

use App\Agent\Domain\ToolResult;

interface ToolInterface
{
    public function name(): string;

    public function specification(): array;

    public function run(object $case, array $state, array $arguments, string $workId): ToolResult;
}
