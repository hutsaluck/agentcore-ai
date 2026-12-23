<?php

return [
    'use' => 'default',
    'prefix' => env('HORIZON_PREFIX', 'agentcore_horizon:'),
    'defaults' => [
        'cases' => [
            'connection' => 'redis', 'queue' => ['default'],
            'balance' => 'auto', 'autoScalingStrategy' => 'time',
            'minProcesses' => 1, 'maxProcesses' => 2, 'memory' => 160, 'maxJobs' => 500,
            'tries' => 1, 'timeout' => 52,
        ],
    ],
    'environments' => [
        'local' => ['cases' => ['maxProcesses' => 3]],
        'testing' => ['cases' => ['maxProcesses' => 2]],
        'staging' => ['cases' => ['maxProcesses' => 4]],
        'production' => ['cases' => ['maxProcesses' => 10, 'balanceMaxShift' => 1, 'balanceCooldown' => 3]],
    ],
];
