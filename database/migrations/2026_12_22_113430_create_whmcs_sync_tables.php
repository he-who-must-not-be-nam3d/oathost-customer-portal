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
            $table->string('whmcs_contact_email')->nullable();
        });

        Schema::create('whmcs_events', function (Blueprint $table) {
            $table->string('event_id', 64)->primary();
            $table->string('event', 80)->index();
            $table->unsignedBigInteger('client_id')->nullable()->index();
            $table->string('resource_type', 32);
            $table->string('resource_id', 191)->nullable();
            $table->string('event_ref', 191)->nullable();
            $table->timestampTz('occurred_at')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('queued_at')->nullable();
            $table->timestampTz('processed_at')->nullable();
            $table->string('last_error', 191)->nullable();
            $table->timestampsTz();
            $table->index(['status', 'queued_at']);
            $table->index(['status', 'processed_at']);
        });

        Schema::create('whmcs_sync_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('whmcs_customer_id');
            $table->string('resource', 40);
            $table->string('status', 20)->default('queued');
            $table->timestampTz('attempted_at')->nullable();
            $table->timestampTz('succeeded_at')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->string('last_error', 191)->nullable();
            $table->timestampsTz();
            $table->unique(['user_id', 'whmcs_customer_id', 'resource'], 'whmcs_sync_states_user_customer_resource_unique');
            $table->index(['status', 'attempted_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whmcs_sync_states');
        Schema::dropIfExists('whmcs_events');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('whmcs_contact_email');
        });
    }
};
