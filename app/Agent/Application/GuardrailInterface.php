<?php

namespace App\Agent\Application;

interface GuardrailInterface
{
    public function valid(ToolInterface $tool, \stdClass $arguments): bool;
}
