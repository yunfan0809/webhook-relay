<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('event');
            $t->unique(['user_id', 'event']);
            $t->string('mode');
            $t->string('status')->default('queued');
            $t->integer('attempts')->default(0);
            $t->integer('generation')->default(0);
            $t->timestamps();
        });
        Schema::create('receipts', function (Blueprint $t) {
            $t->foreignId('delivery_id')->primary()->constrained('deliveries');
            $t->timestamp('completed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('deliveries');
    }
};
