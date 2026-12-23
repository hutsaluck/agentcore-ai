<?php

namespace App\Agent\Application;

use App\Agent\Domain\ToolResult;
use Closure;

final readonly class RegisteredTool implements ToolInterface
{
    public function __construct(
        private string $id,
        private string $description,
        private string $risk,
        private array $properties,
        private Closure $handler,
    ) {}

    public function name(): string
    {
        return $this->id;
    }

    public function specification(): array
    {
        return [
            'name' => $this->id, 'description' => $this->description, 'risk' => $this->risk,
            'timeout_seconds' => 5, 'retry' => 'transaction_rollback_only',
            'idempotency' => 'work_checkpoint', 'audit' => 'result_metadata',
            'parameters' => [
                'type' => 'object', 'properties' => (object) $this->properties,
                'required' => array_keys($this->properties), 'additionalProperties' => false,
            ],
        ];
    }

    public function run(object $case, array $state, array $arguments, string $workId): ToolResult
    {
        return ($this->handler)($case, $state, $arguments, $workId);
    }
}
