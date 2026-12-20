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
            $table->string('firstname', 100)->nullable();
            $table->string('lastname', 100)->nullable();
            $table->string('companyname', 191)->nullable();
            $table->string('address1', 191)->nullable();
            $table->string('address2', 191)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('postcode', 32)->nullable();
            $table->string('country', 2)->nullable();
            $table->string('phonenumber', 40)->nullable();
            $table->string('password')->nullable()->change();
            $table->string('status')->default('active')->index();
            $table->string('google_id')->nullable()->unique();
            $table->unsignedBigInteger('whmcs_customer_id')->nullable()->unique();
            $table->string('whmcs_provisioning_status')->default('pending_details');
            $table->timestampTz('whmcs_provisioned_at')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestampTz('two_factor_confirmed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropUnique(['whmcs_customer_id']);
            $table->dropIndex(['status']);
            $table->dropColumn([
                'firstname',
                'lastname',
                'companyname',
                'address1',
                'address2',
                'city',
                'state',
                'postcode',
                'country',
                'phonenumber',
                'status',
                'google_id',
                'whmcs_customer_id',
                'whmcs_provisioning_status',
                'whmcs_provisioned_at',
                'two_factor_secret',
                'two_factor_recovery_codes',
                'two_factor_confirmed_at',
            ]);
            $table->string('password')->nullable(false)->change();
        });
    }
};
