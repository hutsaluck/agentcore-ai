<?php

namespace App\Agent\Infrastructure;

use App\Agent\Application\LLMProviderInterface;
use App\Agent\Domain\Decision;
use Illuminate\Support\Facades\RateLimiter;

final class ModelGateway implements LLMProviderInterface
{
    private const ADAPTERS = [
        'mock' => MockLLMProvider::class, 'openai' => OpenAIProvider::class, 'anthropic' => AnthropicProvider::class,
        'gemini' => GeminiProvider::class, 'ollama' => OllamaProvider::class,
    ];

    public function reservations(): array
    {
        $providers = $this->routes();
        $tokens = (int) config('agentcore.request_tokens');
        $cost = array_sum(array_map(fn ($name) => (int) config("agentcore.providers.$name.rate", 0) * $tokens, $providers));

        return [count(array_diff($providers, ['mock'])) * $tokens, $cost];
    }

    public function decide(array $context, array $tools): Decision
    {
        foreach ($this->routes() as $name) {
            if (! isset(self::ADAPTERS[$name])) {
                throw new ProviderUnavailable('unknown_provider');
            }
            if ($name === 'mock') {
                return app(MockLLMProvider::class)->decide($context, $tools);
            }
            if (RateLimiter::tooManyAttempts("model-breaker:$name", 5) || RateLimiter::tooManyAttempts("model-rate:$name", 30)) {
                continue;
            }
            RateLimiter::hit("model-rate:$name", 60);
            try {
                return app(self::ADAPTERS[$name])->decide($context, $tools);
            } catch (ProviderUnavailable) {
                RateLimiter::hit("model-breaker:$name", 60);
            }
        }

        throw new ProviderUnavailable('model_unavailable');
    }

    private function routes(): array
    {
        $primary = (string) config('agentcore.provider');
        $fallback = config('agentcore.fallback');

        return $primary !== 'mock' && is_string($fallback) && $fallback !== 'mock' && $fallback !== '' && $fallback !== $primary
            ? [$primary, $fallback] : [$primary];
    }
}
