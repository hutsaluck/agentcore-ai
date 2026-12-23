<?php

namespace App\Agent\Infrastructure;

final class GeminiProvider extends HttpModelProvider
{
    protected function name(): string
    {
        return 'gemini';
    }

    protected function request(string $model, string $key, string $instructions, string $context, array $tools, int $maxOutput): array
    {
        return ['https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($model).':generateContent', ['x-goog-api-key' => $key], [
            'systemInstruction' => ['parts' => [['text' => $instructions]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $context]]]],
            'generationConfig' => ['maxOutputTokens' => $maxOutput],
            'toolConfig' => ['functionCallingConfig' => ['mode' => 'ANY']],
            'tools' => [['functionDeclarations' => array_map(fn ($t) => [
                'name' => $t['name'], 'description' => $t['description'], 'parametersJsonSchema' => $t['parameters'],
            ], $this->declarations($tools))]],
        ]];
    }

    protected function extract(array $body): array
    {
        $calls = array_filter(data_get($body, 'candidates.0.content.parts', []), fn ($item) => isset($item['functionCall']));

        return [
            array_values(array_map(fn ($item) => ['name' => $item['functionCall']['name'], 'arguments' => $item['functionCall']['args'] ?? []], $calls)),
            data_get($body, 'usageMetadata.totalTokenCount', 0),
        ];
    }
}
