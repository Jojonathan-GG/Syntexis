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
        Schema::create('gateway_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('plan_key', 32);
            $table->string('status', 32)->default('pending');
            $table->string('provider_subscription_id')->nullable();
            $table->string('provider_order_id')->nullable();
            $table->timestamp('period_ends_at')->nullable();
            $table->index(['organization_id', 'provider']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('gateway_subscriptions');
    }
};
