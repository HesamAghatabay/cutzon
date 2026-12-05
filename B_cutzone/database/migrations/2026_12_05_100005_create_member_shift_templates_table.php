<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_shift_templates', function (Blueprint $table) {
            $table->foreignId('salon_member_id')->constrained()->restrictOnDelete();
            $table->foreignId('shift_template_id')->constrained()->restrictOnDelete();

            $table->primary(['salon_member_id', 'shift_template_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_shift_templates');
    }
};
