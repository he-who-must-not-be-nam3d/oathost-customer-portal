<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->string('category', 32)->nullable();
            $table->index(['category', 'read_at']);
        });

        DB::table('notifications')
            ->select(['id', 'data'])
            ->orderBy('id')
            ->chunkById(250, function ($notifications): void {
                foreach ($notifications as $notification) {
                    $data = is_string($notification->data) ? json_decode($notification->data, true) : [];
                    $event = is_array($data) && is_string($data['event'] ?? null) ? explode(':', $data['event'], 2)[0] : '';
                    $category = is_array($data) && is_string($data['category'] ?? null)
                        ? $data['category']
                        : explode('.', $event, 2)[0];

                    if (! in_array($category, ['account', 'hosting', 'domains', 'billing', 'payments', 'support', 'announcements', 'security'], true)) {
                        $category = 'account';
                    }

                    DB::table('notifications')->where('id', $notification->id)->update(['category' => $category]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex(['category', 'read_at']);
            $table->dropColumn('category');
        });
    }
};
