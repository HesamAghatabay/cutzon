<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Only gateway references are stored here. Never store card numbers.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('gateway', 30);
            $table->unsignedBigInteger('amount');
            $table->string('status', 20)->default('pending');
            $table->string('gateway_ref', 100)->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'gateway_ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
