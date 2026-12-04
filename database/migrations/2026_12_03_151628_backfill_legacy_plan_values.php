<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Legacy plan values and the pre-Ledger indigo default.
     */
    public function up(): void
    {
        DB::table('organizations')
            ->whereIn('plan', ['starter', 'growth', 'enterprise'])
            ->update(['plan' => 'free']);

        DB::table('organizations')
            ->where('brand_color', '#6366f1')
            ->update(['brand_color' => '#D6462F']);

        DB::table('users')
            ->where('avatar_color', '#6366f1')
            ->update(['avatar_color' => '#D6462F']);

        Schema::table('organizations', function (Blueprint $table) {
            $table->string('plan')->default('free')->change();
            $table->string('brand_color')->default('#D6462F')->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar_color')->default('#D6462F')->change();
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('plan')->default('starter')->change();
            $table->string('brand_color')->default('#6366f1')->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar_color')->default('#6366f1')->change();
        });
    }
};
