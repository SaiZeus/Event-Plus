<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('extra_person_enabled')->default(false);

            $table->decimal('extra_person_price', 10, 2)->default(0);

            $table->unsignedInteger('extra_person_allowance')->default(0);

            $table->boolean('extra_person_counts_overall_capacity')
                ->default(true);

            $table->boolean('extra_person_counts_category_capacity')
                ->default(true);

            // same = use sponsor's category
            // select = allow customer to select a category
            $table->string('extra_person_category_mode', 20)
                ->default('same');

            // Registration fields displayed for Extra Person tickets
            $table->json('extra_person_enabled_fields')->nullable();
        });

        Schema::table('attendees', function (Blueprint $table) {
            $table->string('registration_type', 20)
                ->default('original');

            $table->unsignedBigInteger('sponsor_attendee_id')
                ->nullable()
                ->index();

            $table->foreign('sponsor_attendee_id')
                ->references('id')
                ->on('attendees')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendees', function (Blueprint $table) {
            $table->dropForeign(['sponsor_attendee_id']);
            $table->dropColumn([
                'registration_type',
                'sponsor_attendee_id',
            ]);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn([
                'extra_person_enabled',
                'extra_person_price',
                'extra_person_allowance',
                'extra_person_counts_overall_capacity',
                'extra_person_counts_category_capacity',
                'extra_person_category_mode',
                'extra_person_enabled_fields',
            ]);
        });
    }
};
