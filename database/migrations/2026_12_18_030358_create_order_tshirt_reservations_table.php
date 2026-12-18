<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_tshirt_reservations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('order_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('event_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('ticket_category_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->string('size', 20);
            $table->unsignedInteger('quantity');

            $table->enum('status', [
                'reserved',
                'confirmed',
                'released',
            ])->default('reserved');

            $table->timestamp('expires_at')->nullable();

            $table->timestamps();

            // Order reservation lookup
            $table->index(
                ['order_id', 'status'],
                'otsr_order_status_idx'
            );

            // Stock reservation lookup
            $table->index(
                ['event_id', 'ticket_category_id', 'size', 'status'],
                'otsr_stock_status_idx'
            );

            // Expiration lookup
            $table->index(
                ['status', 'expires_at'],
                'otsr_expiry_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_tshirt_reservations');
    }
};
