<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

final class MembershipController extends Controller
{
    private const ROLES = ['admin', 'operator', 'approver', 'viewer'];

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('manage-members');
        $tenant = $request->user()->tenant_id;

        return response()->json([
            'members' => DB::table('users')->where('tenant_id', $tenant)->orderBy('name')->orderBy('id')->limit(100)
                ->get(['id', 'name', 'email', 'role', 'disabled_at']),
            'events' => DB::table('membership_events')->where('tenant_id', $tenant)->latest('id')->limit(20)
                ->get(['id', 'actor_id', 'subject_id', 'kind', 'role', 'created_at']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('manage-members');
        $input = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email:rfc|lowercase|max:254',
            'password' => 'required|string|min:16|max:72',
            'role' => ['required', Rule::in(self::ROLES)],
        ]);
        $actor = $request->user();
        $password = Hash::make($input['password']);
        $id = DB::transaction(function () use ($actor, $input, $password) {
            $stored = DB::table('users')->insertOrIgnore([
                'tenant_id' => $actor->tenant_id, 'name' => $input['name'], 'email' => $input['email'],
                'password' => $password, 'role' => $input['role'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            abort_unless($stored === 1, 409, 'The member could not be created.');
            $id = DB::table('users')->where('tenant_id', $actor->tenant_id)->where('email', $input['email'])->value('id');
            $this->audit($actor, (int) $id, 'created', $input['role']);

            return $id;
        }, 3);

        return response()->json(['id' => $id], 201);
    }

    public function update(Request $request, int $memberId): JsonResponse
    {
        Gate::authorize('manage-members');
        $actor = $request->user();
        abort_if($actor->id === $memberId, 409, 'Your own role and access cannot be changed here.');
        $input = $request->validate(['role' => ['required', Rule::in(self::ROLES)], 'disabled' => 'required|boolean']);
        DB::transaction(function () use ($actor, $memberId, $input) {
            DB::table('tenants')->where('id', $actor->tenant_id)->lockForUpdate()->first();
            $authority = DB::table('users')->where('tenant_id', $actor->tenant_id)->where('id', $actor->id)->first();
            abort_unless($authority?->role === 'admin' && $authority->disabled_at === null, 403);
            $query = DB::table('users')->where('tenant_id', $actor->tenant_id)->where('id', $memberId);
            abort_unless((clone $query)->lockForUpdate()->first(), 404);
            $query->update(['role' => $input['role'], 'disabled_at' => $input['disabled'] ? now() : null, 'updated_at' => now()]);
            DB::table('sessions')->where('user_id', $memberId)->delete();
            $this->audit($actor, $memberId, $input['disabled'] ? 'disabled' : 'updated', $input['role']);
        }, 3);

        return response()->json(['id' => $memberId, 'role' => $input['role'], 'disabled' => $input['disabled']]);
    }

    private function audit(object $actor, int $member, string $kind, string $role): void
    {
        DB::table('membership_events')->insert([
            'tenant_id' => $actor->tenant_id, 'actor_id' => $actor->id, 'subject_id' => $member,
            'kind' => $kind, 'role' => $role, 'created_at' => now(),
        ]);
    }
}
