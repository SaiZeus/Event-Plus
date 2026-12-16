<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('group_name')->nullable()->after('group_buy_name');
        });

        Schema::table('event_group_buys', function (Blueprint $table) {
            $table->string('discount_type')
                ->default('fixed')
                ->after('discount_amount');
        });
    }

    public function down(): void
    {
        Schema::table('event_group_buys', function (Blueprint $table) {
            $table->dropColumn('discount_type');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('group_name');
        });
    }
};
