<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('enable_tshirt')->default(false);
            $table->string('tshirt_inventory_mode')
                ->default('shared');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn([
                'enable_tshirt',
                'tshirt_inventory_mode',
            ]);
        });
    }
};
