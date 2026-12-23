<?php

namespace App\Agent\Application;

interface CaseStateRepositoryInterface
{
    public function scoped(string $tenantId, string $caseId, bool $lock = false): object;

    public function advance(object $case, string $kind, array $state, array $fields, array $evidence, ?int $nextStep, ?string $dedupe = null): object;
}
