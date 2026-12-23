<?php

namespace App\Observability;

use Closure;
use Illuminate\Support\Facades\Log;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\API\Trace\TracerInterface;
use OpenTelemetry\Contrib\Otlp\OtlpHttpTransportFactory;
use OpenTelemetry\Contrib\Otlp\SpanExporter;
use OpenTelemetry\SDK\Common\Attribute\Attributes;
use OpenTelemetry\SDK\Resource\ResourceInfo;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;
use Psr\Log\NullLogger;
use Throwable;

final class AgentTelemetry
{
    private bool $initialized = false;

    private ?TracerInterface $tracer = null;

    /** @template T
     * @param  Closure(): T  $operation
     * @return T
     */
    public function span(string $name, array $attributes, Closure $operation, ?string $parent = null): mixed
    {
        $tracer = $this->tracer();
        if (! $tracer) {
            return $operation();
        }

        $builder = $tracer->spanBuilder($name)->setAttributes($attributes);
        if ($parent) {
            $builder->setParent(TraceContextPropagator::getInstance()->extract(['traceparent' => $parent]));
        }
        $span = $builder->startSpan();
        $scope = $span->activate();
        try {
            return $operation();
        } catch (Throwable $error) {
            $span->setStatus(StatusCode::STATUS_ERROR);
            throw $error;
        } finally {
            $scope->detach();
            try {
                $span->end();
            } catch (Throwable) {
                Log::warning('trace_export_failed');
            }
        }
    }

    public function traceparent(): ?string
    {
        $carrier = [];
        TraceContextPropagator::getInstance()->inject($carrier);

        return $carrier['traceparent'] ?? null;
    }

    private function tracer(): ?TracerInterface
    {
        if ($this->initialized) {
            return $this->tracer;
        }
        $this->initialized = true;
        $endpoint = config('agentcore.otel_endpoint');
        if (! is_string($endpoint) || $endpoint === '') {
            return null;
        }

        try {
            $logger = new NullLogger;
            $transport = (new OtlpHttpTransportFactory)->withLogger($logger)
                ->create($endpoint, 'application/x-protobuf', timeout: 0.4, maxRetries: 0);
            $exporter = new SpanExporter($transport, $logger);
            $this->tracer = TracerProvider::builder()
                ->setResource(ResourceInfo::create(Attributes::create(['service.name' => 'agentcore'])))
                ->addSpanProcessor(new SimpleSpanProcessor($exporter, $logger))
                ->build()->getTracer('agentcore');
        } catch (Throwable) {
            Log::warning('trace_exporter_unavailable');
        }

        return $this->tracer;
    }
}
