<?php

namespace App\Agent\Infrastructure;

final class OllamaProvider extends HttpModelProvider
{
    protected function name(): string
    {
        return 'ollama';
    }

    protected function request(string $model, string $key, string $instructions, string $context, array $tools, int $maxOutput): array
    {
        $declarations = $this->declarations($tools);
        $body = [
            'model' => $model, 'stream' => false, 'think' => false,
            'options' => ['num_predict' => $maxOutput, 'temperature' => 0],
        ];
        if (config('agentcore.providers.ollama.structured')) {
            $body['format'] = [
                'type' => 'object', 'additionalProperties' => false, 'required' => ['name', 'arguments'],
                'properties' => [
                    'name' => ['type' => 'string', 'enum' => array_column($declarations, 'name')],
                    'arguments' => ['type' => 'object'],
                ],
            ];
            $instructions .= "\n".'Return only a JSON decision with name and arguments. Use exactly the declared keys and enum values. Set arguments to {} for a parameterless tool. Available functions: '
                .CaseRepository::json($declarations);
        } else {
            $body['tools'] = array_map(fn ($tool) => ['type' => 'function', 'function' => $tool], $declarations);
        }
        $body['messages'] = [['role' => 'system', 'content' => $instructions], ['role' => 'user', 'content' => $context]];

        return [rtrim((string) config('agentcore.providers.ollama.url'), '/').'/api/chat', [], $body];
    }

    protected function extract(array $body): array
    {
        $tokens = ($body['prompt_eval_count'] ?? 0) + ($body['eval_count'] ?? 0);
        if (config('agentcore.providers.ollama.structured')) {
            $data = data_get($body, 'message.content');
            $call = is_string($data) ? json_decode($data, flags: JSON_THROW_ON_ERROR) : null;
            if (! $call instanceof \stdClass || ! ($call->arguments ?? null) instanceof \stdClass) {
                return [[], $tokens];
            }

            return [[(array) $call], $tokens];
        }

        return [
            array_values(array_map(fn ($item) => $item['function'], data_get($body, 'message.tool_calls', []))),
            $tokens,
        ];
    }
}
