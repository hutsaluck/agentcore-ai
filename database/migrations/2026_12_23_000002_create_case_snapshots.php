<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_snapshots', function (Blueprint $table) {
            $table->foreignUuid('case_id')->constrained('property_cases');
            $table->unsignedInteger('version');
            $table->json('projection');
            $table->timestamp('created_at');
            $table->primary(['case_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_snapshots');
    }
};
