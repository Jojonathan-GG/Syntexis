<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('scope');
            $table->foreignId('dataset_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('status')->default('empty');
            $table->unsignedInteger('version')->default(1);
            $table->json('layout')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'scope', 'dataset_id']);
            $table->index('organization_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboards');
    }
};
