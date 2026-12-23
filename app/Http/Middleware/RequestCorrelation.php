<?php

namespace App\Http\Middleware;

use App\Observability\AgentTelemetry;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class RequestCorrelation
{
    public function __construct(private readonly AgentTelemetry $telemetry) {}

    public function handle(Request $request, Closure $next): Response
    {
        $id = Str::uuid()->toString();
        Context::add('request_id', $id);
        $response = $request->is('ready', 'up', 'metrics')
            ? $next($request)
            : $this->telemetry->span('http.request', ['request.id' => $id, 'http.request.method' => $request->method()], fn () => $next($request));
        $response->headers->set('X-Request-ID', $id);
        if ($request->is('api/*') || $request->user()) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
