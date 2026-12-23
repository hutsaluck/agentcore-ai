<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telephony_dispatches', function (Blueprint $table) {
            $table->foreignUuid('id')->primary()->constrained('approvals');
            $table->foreignUuid('case_id')->constrained('property_cases');
            $table->string('kind', 24);
            $table->string('status', 24);
            $table->timestamp('started_at')->nullable();
            $table->string('provider_reference', 100)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['case_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telephony_dispatches');
    }
};
