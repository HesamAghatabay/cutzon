<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salon_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salon_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->boolean('is_owner')->default(false);
            $table->boolean('is_barber')->default(false);
            $table->unsignedSmallInteger('free_cancel_hours')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('left_at')->nullable();
            $table->timestamps();

            $table->unique(['salon_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salon_members');
    }
};
