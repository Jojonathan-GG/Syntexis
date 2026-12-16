<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Uploaded CSV contents live in the database so they survive
        // ephemeral container filesystems (e.g. Render free tier deploys).
        Schema::create('connection_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('path', 1000)->unique();
            $table->string('original_name')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->longText('contents');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connection_files');
    }
};
