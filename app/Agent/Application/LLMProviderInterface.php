<?php

namespace App\Agent\Application;

use App\Agent\Domain\Decision;

interface LLMProviderInterface
{
    public function decide(array $context, array $tools): Decision;
}
