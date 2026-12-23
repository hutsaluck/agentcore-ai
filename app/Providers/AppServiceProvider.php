<?php

namespace App\Providers;

use App\Agent\Application\AgentOrchestrator;
use App\Agent\Application\AgentOrchestratorInterface;
use App\Agent\Application\AgentRuntime;
use App\Agent\Application\AgentRuntimeInterface;
use App\Agent\Application\CaseStateRepositoryInterface;
use App\Agent\Application\GuardrailInterface;
use App\Agent\Application\LLMProviderInterface;
use App\Agent\Application\MemoryStoreInterface;
use App\Agent\Application\PolicyEngineInterface;
use App\Agent\Application\ToolExecutor;
use App\Agent\Application\ToolExecutorInterface;
use App\Agent\Application\ToolRegistryInterface;
use App\Agent\Infrastructure\CaseMemory;
use App\Agent\Infrastructure\CaseRepository;
use App\Agent\Infrastructure\ModelGateway;
use App\Agent\Infrastructure\PropertyTools;
use App\Models\User;
use App\Observability\AgentTelemetry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AgentTelemetry::class);
        $this->app->singleton(AgentOrchestratorInterface::class, AgentOrchestrator::class);
        $this->app->singleton(ToolRegistryInterface::class, PropertyTools::class);
        $this->app->bind(CaseStateRepositoryInterface::class, CaseRepository::class);
        $this->app->bind(MemoryStoreInterface::class, CaseMemory::class);
        $this->app->bind(ToolExecutorInterface::class, ToolExecutor::class);
        $this->app->bind(GuardrailInterface::class, ToolExecutor::class);
        $this->app->bind(PolicyEngineInterface::class, ToolExecutor::class);
        $this->app->bind(AgentRuntimeInterface::class, AgentRuntime::class);
        $this->app->bind(LLMProviderInterface::class, ModelGateway::class);
    }

    public function boot(): void
    {
        RateLimiter::for('workspace-api', fn (Request $request) => Limit::perMinute(120)->by((string) $request->user()->id));
        RateLimiter::for('case-create', fn (Request $request) => Limit::perMinute(20)->by((string) $request->user()->id));
        RateLimiter::for('sandbox-call', fn (Request $request) => Limit::perMinute(12)->by((string) $request->user()->id));
        Gate::define('operate-cases', fn (User $user) => $user->tenant_id && in_array($user->role, ['admin', 'operator'], true));
        Gate::define('decide-approval', fn (User $user) => $user->tenant_id && in_array($user->role, ['admin', 'approver'], true));
        Gate::define('manage-members', fn (User $user) => $user->tenant_id && $user->role === 'admin');
        Gate::define('viewHorizon', fn (User $user) => false);
        Broadcast::channel('tenant.{tenant}', fn (User $user, string $tenant) => $user->tenant_id === $tenant && $user->disabled_at === null);
    }
}
