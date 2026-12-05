<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Statuses that occupy a slot. Keep this list in sync with Booking::ACTIVE_STATUSES.
     * Cancelled bookings are not in the list, so a cancelled slot can be booked again.
     */
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('salon_id')->constrained()->restrictOnDelete();
            $table->foreignId('salon_member_id')->constrained()->restrictOnDelete();
            $table->foreignId('availability_slot_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('guest_name', 100)->nullable();
            $table->string('guest_phone', 20)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 30)->default('pending');
            $table->string('source', 20)->default('online');
            $table->unsignedBigInteger('commission_amount')->default(0);
            $table->unsignedBigInteger('penalty_amount')->default(0);
            $table->dateTime('free_cancel_until')->nullable();
            $table->unsignedTinyInteger('active_slot_key')
                ->storedAs("IF(status IN ('pending','confirmed','completed','no_show'), 1, NULL)");
            $table->timestamps();

            $table->unique(['salon_member_id', 'starts_at', 'active_slot_key'], 'bookings_one_active_per_slot');
            $table->index(['customer_user_id', 'starts_at']);
            $table->index(['salon_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
