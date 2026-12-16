<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_tshirt_stocks', function (Blueprint $table) {
            $table->id();

            $table->foreignId('event_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('ticket_category_id')
                ->nullable()
                ->constrained()
                ->cascadeOnDelete();

            $table->string('size', 20);
            $table->unsignedInteger('quantity')->default(0);

            $table->timestamps();

            $table->unique(
                ['event_id', 'ticket_category_id', 'size'],
                'event_tshirt_stock_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_tshirt_stocks');
    }
};
