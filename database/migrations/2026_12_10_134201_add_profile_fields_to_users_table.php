<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar_path')->nullable()->after('avatar_color');
            $table->text('bio')->nullable()->after('avatar_path');
            $table->string('phone', 30)->nullable()->after('bio');
            $table->string('job_title', 100)->nullable()->after('phone');
            $table->string('timezone', 64)->default('UTC')->after('job_title');
            $table->string('theme', 10)->default('system')->after('timezone');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'avatar_path',
                'bio',
                'phone',
                'job_title',
                'timezone',
                'theme',
            ]);
        });
    }
};
