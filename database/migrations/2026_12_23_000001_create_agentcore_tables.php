<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->nullable()->constrained();
            $table->string('role', 24)->default('viewer');
        });
        Schema::create('directory', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained();
            $table->string('kind', 24);
            $table->string('label');
            $table->json('details');
            $table->index(['tenant_id', 'kind']);
        });
        Schema::create('property_cases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained();
            $table->string('title', 160);
            $table->foreignUuid('customer_id')->constrained('directory');
            $table->foreignUuid('property_id')->constrained('directory');
            $table->string('case_type', 32);
            $table->string('status', 24);
            $table->string('priority', 24);
            $table->string('active_agent', 24);
            $table->string('open_key', 100)->nullable();
            $table->json('state');
            $table->unsignedInteger('version');
            $table->unsignedInteger('reserved_tokens')->default(0);
            $table->unsignedBigInteger('reserved_micros')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'open_key']);
            $table->index(['tenant_id', 'status', 'updated_at']);
        });
        Schema::create('case_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignUuid('case_id')->constrained('property_cases');
            $table->unsignedInteger('version');
            $table->string('kind', 48);
            $table->string('dedupe', 100)->nullable();
            $table->json('data');
            $table->timestamp('created_at');
            $table->unique(['case_id', 'version']);
            $table->unique(['case_id', 'dedupe']);
        });
        Schema::create('case_messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignUuid('case_id')->constrained('property_cases');
            $table->string('actor', 32);
            $table->text('ciphertext');
            $table->timestamp('created_at')->index();
            $table->index(['case_id', 'id']);
        });
        Schema::create('agent_work', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('case_id')->constrained('property_cases');
            $table->unsignedInteger('version');
            $table->unsignedSmallInteger('step');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->uuid('lease')->nullable();
            $table->timestamp('leased_until')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unique(['case_id', 'version']);
            $table->index(['finished_at', 'available_at', 'leased_until']);
        });
        Schema::create('agent_checkpoints', function (Blueprint $table) {
            $table->foreignUuid('work_id')->primary()->constrained('agent_work');
            $table->foreignUuid('case_id')->constrained('property_cases');
            $table->string('agent', 24);
            $table->string('tool', 64);
            $table->string('outcome', 32);
            $table->json('result');
            $table->unsignedInteger('latency_ms');
            $table->unsignedInteger('tokens');
            $table->unsignedBigInteger('cost_micros');
            $table->string('provider', 80);
            $table->timestamp('created_at');
            $table->index(['case_id', 'created_at']);
        });
        Schema::create('approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('case_id')->constrained('property_cases');
            $table->string('tool', 64);
            $table->json('arguments');
            $table->unsignedInteger('case_version');
            $table->string('status', 24);
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index(['case_id', 'status']);
        });
        Schema::create('communications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('case_id')->constrained('property_cases');
            $table->string('kind', 48);
            $table->string('recipient', 32);
            $table->string('status', 24);
            $table->timestamp('created_at');
            $table->index(['case_id', 'created_at']);
        });
        Schema::create('call_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained();
            $table->foreignUuid('case_id')->nullable()->constrained('property_cases');
            $table->string('provider', 24);
            $table->string('reference', 100);
            $table->string('status', 32);
            $table->string('route', 24);
            $table->timestamps();
            $table->unique(['provider', 'reference']);
            $table->index(['tenant_id', 'created_at']);
        });
        Schema::create('appointments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('case_id')->unique()->constrained('property_cases');
            $table->foreignUuid('contractor_id')->constrained('directory');
            $table->dateTimeTz('starts_at');
            $table->unique(['contractor_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        foreach (['appointments', 'call_sessions', 'communications', 'approvals', 'agent_checkpoints', 'agent_work', 'case_messages', 'case_events', 'property_cases', 'directory'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('tenant_id'));
        Schema::dropIfExists('tenants');
    }
};
