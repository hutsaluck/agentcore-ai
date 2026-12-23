<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WorkspaceMembershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_provision_and_disable_same_tenant_member(): void
    {
        config(['agentcore.demo_password' => 'test-only------------']);
        $this->seed();
        $admin = User::query()->where('email', 'operator@agentcore.test')->firstOrFail();
        $this->actingAs($admin);
        $payload = ['name' => 'Synthetic member', 'role' => 'operator', 'email' => 'another@agentcore.test', 'password' => 'test-only------------'];
        $id = $this->postJson('/api/v1/members', $payload)->assertCreated()->json('id');
        $this->getJson('/api/v1/members')->assertOk()->assertJsonFragment(['email' => 'another@agentcore.test']);
        $this->assertDatabaseMissing('users', ['id' => $id, 'password' => $payload['password']]);
        $this->postJson('/api/v1/members/'.$admin->id, ['role' => 'viewer', 'disabled' => true])->assertConflict();

        $other = Str::uuid()->toString();
        DB::table('tenants')->insert(['id' => $other, 'name' => 'Other tenant']);
        $member = User::factory()->create();
        DB::table('users')->where('id', $member->id)->update(['tenant_id' => $other]);
        $this->postJson('/api/v1/members/'.$member->id, ['role' => 'operator', 'disabled' => true])->assertNotFound();

        $this->postJson('/api/v1/members/'.$id, ['role' => 'approver', 'disabled' => true])->assertOk();
        $this->assertDatabaseHas('membership_events', ['subject_id' => $id, 'kind' => 'disabled', 'role' => 'approver']);
        $this->actingAs(User::query()->findOrFail($id));
        $this->getJson('/api/v1/cases')->assertForbidden();
    }
}
