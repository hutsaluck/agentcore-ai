<?php

namespace App\Agent\Infrastructure;

use App\Agent\Application\CaseStateRepositoryInterface;
use App\Agent\Domain\CaseState;
use App\Observability\AgentTelemetry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class CaseRepository implements CaseStateRepositoryInterface
{
    public function __construct(private readonly AgentTelemetry $telemetry) {}

    public function scoped(string $tenantId, string $caseId, bool $lock = false): object
    {
        $query = DB::table('property_cases')->where('tenant_id', $tenantId)->where('id', $caseId);
        $case = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($case === null, 404);

        return $case;
    }

    public function open(string $tenant, string $title, string $customer, string $property, string $type, string $priority): array
    {
        $key = $property.':'.$type;
        try {
            return DB::transaction(function () use ($tenant, $title, $customer, $property, $type, $priority, $key) {
                $owner = DB::table('directory')->where('tenant_id', $tenant)->where('kind', 'customer')->where('id', $customer)->first();
                $asset = DB::table('directory')->where('tenant_id', $tenant)->where('kind', 'property')->where('id', $property)->first();
                abort_unless($owner && $asset && data_get(json_decode($asset->details, true), 'customer_id') === $customer, 422, 'Customer and property do not match.');
                $existing = DB::table('property_cases')->where('tenant_id', $tenant)->where('open_key', $key)->first();
                if ($existing) {
                    return [$existing, false];
                }

                $id = (string) Str::uuid();
                $state = CaseState::initial();
                $state['participants'] = ['customer' => $customer];
                DB::table('property_cases')->insert([
                    'id' => $id, 'tenant_id' => $tenant, 'title' => $title, 'customer_id' => $customer,
                    'property_id' => $property, 'case_type' => $type, 'status' => 'new',
                    'priority' => $priority, 'active_agent' => 'supervisor', 'open_key' => $key,
                    'state' => self::json($state), 'version' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $case = $this->scoped($tenant, $id, true);

                return [$this->advance($case, 'case.created', $state, [], [], 0), true];
            });
        } catch (QueryException $error) {
            $existing = DB::table('property_cases')->where('tenant_id', $tenant)->where('open_key', $key)->first();
            if ($existing && in_array((string) $error->getCode(), ['23505', '23000'], true)) {
                return [$existing, false];
            }

            throw $error;
        }
    }

    public function advance(object $case, string $kind, array $state, array $fields, array $evidence, ?int $nextStep, ?string $dedupe = null): object
    {
        $version = $case->version + 1;
        $changes = $fields + ['state' => self::json($state), 'version' => $version, 'updated_at' => now()];
        abort_unless(DB::table('property_cases')->where('tenant_id', $case->tenant_id)->where('id', $case->id)->where('version', $case->version)->update($changes) === 1, 409, 'Case changed.');
        DB::table('case_events')->insert([
            'case_id' => $case->id, 'version' => $version, 'kind' => $kind,
            'data' => self::json($evidence), 'dedupe' => $dedupe, 'created_at' => now(),
        ]);
        if ($kind !== 'agent.decision' || $nextStep === null || $version % 10 === 0) {
            unset($state['agent_memory'], $state['recent_decisions'], $state['result_history']);
            DB::table('case_snapshots')->insert([
                'case_id' => $case->id, 'version' => $version, 'created_at' => now(),
                'projection' => self::json([
                    'status' => $fields['status'] ?? $case->status,
                    'priority' => $fields['priority'] ?? $case->priority,
                    'agent' => $fields['active_agent'] ?? $case->active_agent,
                    'state' => $state,
                ]),
            ]);
        }
        if ($nextStep !== null) {
            DB::table('agent_work')->insert([
                'id' => Str::uuid()->toString(), 'case_id' => $case->id, 'version' => $version,
                'step' => $nextStep, 'available_at' => now(), 'traceparent' => $this->telemetry->traceparent(),
            ]);
        }

        if (config('broadcasting.default') === 'reverb') {
            DB::afterCommit(function () use ($case, $version) {
                try {
                    event(new CaseChanged($case->tenant_id, $case->id, $version));
                } catch (\Throwable) {
                    Log::warning('case_broadcast_unavailable', ['case_id' => $case->id]);
                }
            });
        }

        return $this->scoped($case->tenant_id, $case->id);
    }

    public static function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
