<?php

use App\Http\Controllers\MembershipController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\TelephonyController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Middleware\EnsureWorkspaceMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/login', [SessionController::class, 'login'])->middleware('guest')->name('login');
Route::post('/login', [SessionController::class, 'authenticate'])->middleware(['guest', 'throttle:8,1']);
Route::post('/logout', [SessionController::class, 'logout'])->middleware('auth');
Route::get('/ready', function () {
    try {
        DB::selectOne('select 1 from tenants limit 1');
        Cache::get('agentcore:readiness');
    } catch (Throwable) {
        return response()->json(['status' => 'unavailable'], 503);
    }

    return response()->json(['status' => 'ready']);
});
Route::get('/metrics', function () {
    abort_unless(in_array(request()->ip(), ['127.0.0.1', '::1'], true) || request()->header('Host') === 'web:8081', 404);
    $outbox = DB::table('agent_work')->whereNull('finished_at')->count();
    $steps = DB::table('agent_checkpoints')->count();

    return response("# TYPE agentcore_outbox_pending gauge\nagentcore_outbox_pending $outbox\n# TYPE agentcore_agent_steps counter\nagentcore_agent_steps $steps\n", headers: ['Content-Type' => 'text/plain; version=0.0.4']);
});
Route::post('/webhooks/twilio/voice', [TelephonyController::class, 'twilio'])->middleware('throttle:120,1');
Route::post('/webhooks/twilio/route', [TelephonyController::class, 'twilioRoute'])->middleware('throttle:120,1');
Route::post('/webhooks/twilio/status', [TelephonyController::class, 'twilioStatus'])->middleware('throttle:120,1');
Route::post('/webhooks/vonage/answer', [TelephonyController::class, 'vonage'])->middleware('throttle:120,1');
Route::middleware(['auth', EnsureWorkspaceMember::class])->group(function () {
    Broadcast::routes(['middleware' => ['web', 'auth', 'throttle:120,1', EnsureWorkspaceMember::class]]);

    Route::get('/', [WorkspaceController::class, 'page'])->name('dashboard');
    Route::get('/members', fn (Request $request, WorkspaceController $workspace) => $workspace->page($request, 'members'))->middleware('can:manage-members');
    Route::get('/{view}', [WorkspaceController::class, 'page'])->whereIn('view', ['agents', 'cases', 'inspector', 'telephony', 'playground', 'approvals']);
    Route::prefix('api/v1')->middleware('throttle:workspace-api')->group(function () {
        Route::get('/members', [MembershipController::class, 'index']);
        Route::post('/members', [MembershipController::class, 'store'])->middleware('throttle:case-create');
        Route::post('/members/{memberId}', [MembershipController::class, 'update'])->whereNumber('memberId');
        Route::get('/overview', [WorkspaceController::class, 'overview']);
        Route::get('/directory', [WorkspaceController::class, 'directory']);
        Route::get('/cases', [WorkspaceController::class, 'cases']);
        Route::post('/cases', [WorkspaceController::class, 'store'])->middleware('throttle:case-create');
        Route::get('/cases/{caseId}', [WorkspaceController::class, 'show'])->whereUuid('caseId');
        Route::post('/cases/{caseId}/events', [WorkspaceController::class, 'signal'])->whereUuid('caseId');
        Route::post('/cases/{caseId}/control', [WorkspaceController::class, 'control'])->whereUuid('caseId');
        Route::post('/cases/{caseId}/approvals/{approvalId}', [WorkspaceController::class, 'approve'])->whereUuid(['caseId', 'approvalId']);
        Route::get('/approvals', [WorkspaceController::class, 'approvals']);
        Route::get('/calls', [WorkspaceController::class, 'calls']);
        Route::post('/calls/simulate', [TelephonyController::class, 'simulate'])->middleware('throttle:sandbox-call');
        Route::post('/calls/{callId}/handoff', [TelephonyController::class, 'handoff'])->whereUuid('callId');
    });
});
