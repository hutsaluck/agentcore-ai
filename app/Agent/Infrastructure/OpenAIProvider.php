<?php

namespace App\Agent\Infrastructure;

final class OpenAIProvider extends HttpModelProvider
{
    protected function name(): string
    {
        return 'openai';
    }

    protected function request(string $model, string $key, string $instructions, string $context, array $tools, int $maxOutput): array
    {
        return ['https://api.openai.com/v1/responses', ['Authorization' => 'Bearer '.$key], [
            'model' => $model, 'instructions' => $instructions, 'input' => $context,
            'stream' => (bool) config('agentcore.providers.openai.stream'),
            'store' => false, 'max_output_tokens' => $maxOutput,
            'tools' => array_map(fn ($tool) => ['type' => 'function', 'strict' => true] + $tool, $this->declarations($tools)),
            'tool_choice' => 'required', 'parallel_tool_calls' => false,
        ]];
    }

    protected function extract(array $body): array
    {
        return [
            array_values(array_filter($body['output'] ?? [], fn ($item) => ($item['type'] ?? null) === 'function_call')),
            $body['usage']['total_tokens'] ?? 0,
        ];
    }
}
