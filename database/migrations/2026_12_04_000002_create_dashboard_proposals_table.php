<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dashboard_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('origin');
            $table->json('payload');
            $table->text('rationale')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();

            $table->index(['dashboard_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_proposals');
    }
};
