<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('directives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dataset_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->string('check');
            $table->string('action');
            $table->string('priority')->default('medium');
            $table->string('status')->default('new');
            $table->string('source')->default('rules');
            $table->string('title');
            $table->text('summary');
            $table->json('segment')->nullable();
            $table->json('evidence');
            $table->json('surface');
            $table->json('surface_data');
            $table->unsignedInteger('sample_size');
            $table->string('rule_fingerprint');
            $table->timestamp('computed_at');
            $table->timestamp('ai_phrased_at')->nullable();
            $table->timestamps();

            $table->unique(['dataset_id', 'key']);
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('directives');
    }
};
