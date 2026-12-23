<?php

declare(strict_types=1);

use App\Agent\Infrastructure\CaseEvaluator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || config('database.default') !== 'pgsql'
    || ! str_ends_with((string) config('database.connections.pgsql.database'), '_test')
    || config('agentcore.provider') !== 'mock') {
    fwrite(STDERR, "Use a dedicated PostgreSQL database ending in _test with APP_ENV=testing and the mock provider.\n");
    exit(2);
}

$app->make(Kernel::class)->call('db:seed', ['--force' => true]);
$id = DB::table('property_cases')->where('tenant_id', DatabaseSeeder::TENANT)->sole()->id;
$children = [];
for ($worker = 0; $worker < 4; $worker++) {
    $process = new Process([PHP_BINARY, 'artisan', 'agent:drain', '--inline'], $app->basePath());
    $process->setTimeout(30);
    $process->start();
    $children[] = $process;
}
foreach ($children as $process) {
    if ($process->wait() !== 0) {
        fwrite(STDERR, "A probe worker failed.\n");
        exit(1);
    }
}

$expectation = json_decode(file_get_contents(__DIR__.'/../evaluations/cases.json'), true, flags: JSON_THROW_ON_ERROR)['awaiting-contractor'];
$result = $app->make(CaseEvaluator::class)->assess($id, $expectation);
$counts = DB::table('communications')->where('case_id', $id)->where('kind', 'contactContractor')->count();
echo json_encode(['workers' => count($children), 'contractor_contacts' => $counts, 'evaluation' => $result], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;

exit($result['passed'] && $counts === 1 ? 0 : 1);
