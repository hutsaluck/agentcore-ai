<?php

namespace App\Agent\Application;

interface EvaluationInterface
{
    public function assess(string $caseId, array $expectation): array;
}
