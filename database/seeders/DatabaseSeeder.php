<?php

namespace Database\Seeders;

use App\Agent\Infrastructure\CaseRepository;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class DatabaseSeeder extends Seeder
{
    public const TENANT = 'd780c3dd-d5c6-4aa6-83b5-0c8d18863c01';

    public const CUSTOMER = 'd780c3dd-d5c6-4aa6-83b5-0c8d18863c02';

    public const PROPERTY = 'd780c3dd-d5c6-4aa6-83b5-0c8d18863c03';

    public const CONTRACTOR = 'd780c3dd-d5c6-4aa6-83b5-0c8d18863c04';

    public const BACKUP = 'd780c3dd-d5c6-4aa6-83b5-0c8d18863c05';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo seeding is restricted to local and testing environments.');
        }
        $password = (string) config('agentcore.demo_password');
        if (strlen($password) < 16) {
            throw new \RuntimeException('Set a demo password of at least 16 characters.');
        }

        DB::transaction(function () use ($password) {
            $fresh = DB::table('tenants')->insertOrIgnore(['id' => self::TENANT, 'name' => 'Northline Property']);
            DB::table('users')->insertOrIgnore([
                'name' => 'Sandbox operator', 'email' => 'operator@agentcore.test', 'password' => Hash::make($password),
                'role' => 'admin', 'tenant_id' => self::TENANT, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ([
                [self::CUSTOMER, 'customer', 'Riley Morgan', []],
                [self::PROPERTY, 'property', 'The Alden · Unit 204', ['customer_id' => self::CUSTOMER]],
                [self::CONTRACTOR, 'contractor', 'Alden Heating Service', ['available' => true, 'trades' => ['heating', 'plumbing'], 'estimated_cents' => 23500]],
                [self::BACKUP, 'contractor', 'Northline Mechanical', ['available' => true, 'trades' => ['heating', 'plumbing', 'electrical'], 'estimated_cents' => 28000]],
            ] as [$id, $kind, $label, $details]) {
                DB::table('directory')->insertOrIgnore(['id' => $id, 'tenant_id' => self::TENANT, 'kind' => $kind, 'label' => $label, 'details' => CaseRepository::json($details)]);
            }
            if ($fresh && config('agentcore.demo_example')) {
                app(CaseRepository::class)->open(self::TENANT, 'Heating outage at The Alden', self::CUSTOMER, self::PROPERTY, 'heating', 'high');
            }
        });
    }
}
