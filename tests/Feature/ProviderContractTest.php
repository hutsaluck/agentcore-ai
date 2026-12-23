<?php

namespace Tests\Feature;

use App\Agent\Infrastructure\AnthropicProvider;
use App\Agent\Infrastructure\GeminiProvider;
use App\Agent\Infrastructure\OllamaProvider;
use App\Agent\Infrastructure\OpenAIProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ProviderContractTest extends TestCase
{
    public static function providers(): iterable
    {
        yield 'openai' => ['openai', OpenAIProvider::class, 'https://api.openai.com/v1/responses',
            ['output' => [['type' => 'function_call', 'name' => 'waitForEvent', 'arguments' => '{}']], 'usage' => ['total_tokens' => 8]]];
        yield 'anthropic' => ['anthropic', AnthropicProvider::class, 'https://api.anthropic.com/v1/messages',
            ['content' => [['type' => 'tool_use', 'name' => 'waitForEvent', 'input' => (object) []]], 'usage' => ['input_tokens' => 5, 'output_tokens' => 3]]];
        yield 'gemini' => ['gemini', GeminiProvider::class, 'https://generativelanguage.googleapis.com/v1beta/models/synthetic:generateContent',
            ['candidates' => [['content' => ['parts' => [['functionCall' => ['name' => 'waitForEvent', 'args' => (object) []]]]]]], 'usageMetadata' => ['totalTokenCount' => 8]]];
        yield 'ollama' => ['ollama', OllamaProvider::class, 'http://127.0.0.1:11434/api/chat',
            ['message' => ['tool_calls' => [['function' => ['name' => 'waitForEvent', 'arguments' => (object) []]]]], 'prompt_eval_count' => 5, 'eval_count' => 3]];
    }

    public function test_openai_stream_uses_only_the_completed_tool_call(): void
    {
        config(['agentcore.external_models' => true, 'agentcore.providers.openai' => [
            'model' => 'synthetic', 'key' => 'synthetic', 'rate' => 3, 'stream' => true,
        ]]);
        $url = 'https://api.openai.com/v1/responses';
        $delta = json_encode(['type' => 'response.function_call_arguments.delta', 'delta' => '{}'], JSON_THROW_ON_ERROR);
        $completed = json_encode(['type' => 'response.completed', 'response' => [
            'output' => [['type' => 'function_call', 'name' => 'waitForEvent', 'arguments' => '{}']],
            'usage' => ['total_tokens' => 7],
        ]], JSON_THROW_ON_ERROR);
        Http::preventStrayRequests();
        Http::fake([$url => Http::response("data: $delta\r\n\r\ndata: $completed\n\n", 200, ['Content-Type' => 'text/event-stream'])]);
        $tool = ['name' => 'waitForEvent', 'description' => 'Wait for verified evidence.', 'parameters' => ['type' => 'object']];
        $result = app(OpenAIProvider::class)->decide(['status' => 'running'], [$tool]);
        $this->assertSame('waitForEvent', $result->tool);
        $this->assertSame(7, $result->tokens);
        Http::assertSent(fn (Request $request) => $request['stream'] === true);
    }

    public function test_ollama_can_use_a_schema_bound_decision(): void
    {
        config(['agentcore.providers.ollama.model' => 'synthetic', 'agentcore.providers.ollama.structured' => true]);
        $url = 'http://127.0.0.1:11434/api/chat';
        Http::preventStrayRequests();
        Http::fake([$url => Http::response(['message' => ['content' => '{"name":"waitForEvent","arguments":{}}'], 'eval_count' => 9])]);
        $tool = ['name' => 'waitForEvent', 'description' => 'Wait for verified evidence.', 'parameters' => ['type' => 'object']];
        $result = app(OllamaProvider::class)->decide(['status' => 'running'], [$tool]);
        $this->assertSame('waitForEvent', $result->tool);
        $this->assertSame(9, $result->tokens);
        Http::assertSent(fn (Request $request) => $request['format']['properties']['name']['enum'] === ['waitForEvent']);
    }

    #[DataProvider('providers')]
    public function test_normalizes_one_native_tool_call(string $name, string $adapter, string $url, array $response): void
    {
        config(['agentcore.external_models' => true, "agentcore.providers.$name.model" => 'synthetic',
            "agentcore.providers.$name.key" => 'synthetic', "agentcore.providers.$name.rate" => 3]);
        Http::preventStrayRequests();
        Http::fake([$url => Http::response($response)]);
        $tool = ['name' => 'waitForEvent', 'description' => 'Wait for verified evidence.', 'parameters' => ['type' => 'object']];
        $result = app($adapter)->decide(['status' => 'running'], [$tool]);
        $this->assertSame('waitForEvent', $result->tool);
        $this->assertSame(8, $result->tokens);
        $this->assertSame(24, $result->costMicros);
        Http::assertSent(fn (Request $request) => $request->url() === $url
            && str_contains($request->body(), 'waitForEvent') && ! str_contains($request->url(), 'key='));
    }
}
