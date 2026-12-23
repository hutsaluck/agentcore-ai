<?php

use App\Http\Middleware\RequestCorrelation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Sentry\Severity;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(RequestCorrelation::class);
        $middleware->validateCsrfTokens(except: ['webhooks/twilio/voice', 'webhooks/twilio/route', 'webhooks/twilio/status', 'webhooks/vonage/answer']);
        $middleware->trimStrings(except: [fn (Request $request) => $request->is('webhooks/*')]);
        $middleware->convertEmptyStringsToNull(except: [fn (Request $request) => $request->is('webhooks/*')]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (QueryException $error) {
            Log::error('database_query_failed', ['sqlstate' => (string) $error->getCode()]);
        })->stop();
        $exceptions->report(function (Throwable $error) {
            if (config('sentry.dsn')) {
                \Sentry\captureMessage('agentcore.failure.'.class_basename($error), Severity::error());
            }
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
