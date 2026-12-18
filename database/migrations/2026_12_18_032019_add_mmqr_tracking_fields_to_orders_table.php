<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->longText('qr_code_info')->nullable();
            $table->string('qr_reference_no')->nullable()->index();
            $table->timestamp('payment_expires_at')->nullable()->index();
            $table->string('bank_transaction_id')->nullable()->index();
            $table->timestamp('paid_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['qr_reference_no']);
            $table->dropIndex(['payment_expires_at']);
            $table->dropIndex(['bank_transaction_id']);

            $table->dropColumn([
                'qr_code_info',
                'qr_reference_no',
                'payment_expires_at',
                'bank_transaction_id',
                'paid_at',
            ]);
        });
    }
};
