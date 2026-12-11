<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_settings', function (Blueprint $table) {
            $table->boolean('managed_disabled')->default(false)->after('is_enabled');
        });

        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->string('source')->nullable()->after('model');
            $table->index(['organization_id', 'source', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'source', 'created_at']);
            $table->dropColumn('source');
        });

        Schema::table('ai_settings', function (Blueprint $table) {
            $table->dropColumn('managed_disabled');
        });
    }
};
