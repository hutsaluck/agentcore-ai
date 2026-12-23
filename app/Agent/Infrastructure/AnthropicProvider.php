<?php

namespace App\Agent\Infrastructure;

final class AnthropicProvider extends HttpModelProvider
{
    protected function name(): string
    {
        return 'anthropic';
    }

    protected function request(string $model, string $key, string $instructions, string $context, array $tools, int $maxOutput): array
    {
        return ['https://api.anthropic.com/v1/messages', ['x-api-key' => $key, 'anthropic-version' => '2023-06-01'], [
            'model' => $model, 'system' => $instructions, 'messages' => [['role' => 'user', 'content' => $context]], 'max_tokens' => $maxOutput,
            'tools' => array_map(fn ($t) => ['name' => $t['name'], 'description' => $t['description'], 'input_schema' => $t['parameters']], $this->declarations($tools)),
            'tool_choice' => ['type' => 'any', 'disable_parallel_tool_use' => true],
        ]];
    }

    protected function extract(array $body): array
    {
        $calls = array_filter($body['content'] ?? [], fn ($item) => ($item['type'] ?? null) === 'tool_use');

        return [
            array_values(array_map(fn ($item) => ['name' => $item['name'], 'arguments' => $item['input']], $calls)),
            ($body['usage']['input_tokens'] ?? 0) + ($body['usage']['output_tokens'] ?? 0)
                + ($body['usage']['cache_creation_input_tokens'] ?? 0) + ($body['usage']['cache_read_input_tokens'] ?? 0),
        ];
    }
}
