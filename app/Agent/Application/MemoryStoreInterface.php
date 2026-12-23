<?php

namespace App\Agent\Application;

interface MemoryStoreInterface
{
    public function context(object $case): array;
}
