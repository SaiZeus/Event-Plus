<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('lucky_draws', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->text('description')->nullable();
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->unsignedInteger('max_entries')->nullable(); // empty = unlimited
            $t->string('link_mode', 10)->default('optional');  // off|optional|required
            $t->string('photo_mode', 10)->default('optional'); // off|optional|required
            $t->boolean('auto_accept')->default(false);
            $t->timestamps();
        });
        Schema::create('lucky_draw_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lucky_draw_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('phone', 30);
            $t->string('email', 191);
            $t->string('link', 500)->nullable();
            $t->string('photo')->nullable();
            $t->string('status', 10)->default('pending'); // pending|accepted|rejected
            $t->boolean('is_winner')->default(false);
            $t->timestamps();
            $t->unique(['lucky_draw_id', 'email']);
            $t->unique(['lucky_draw_id', 'phone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lucky_draw_entries');
        Schema::dropIfExists('lucky_draws');
    }
};
