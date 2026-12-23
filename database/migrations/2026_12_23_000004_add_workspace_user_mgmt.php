<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('disabled_at')->nullable());
        Schema::create('membership_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignUuid('tenant_id')->constrained();
            $table->foreignId('actor_id')->constrained('users');
            $table->foreignId('subject_id')->constrained('users');
            $table->string('kind', 20);
            $table->string('role', 24);
            $table->timestamp('created_at');
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_events');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('disabled_at'));
    }
};
