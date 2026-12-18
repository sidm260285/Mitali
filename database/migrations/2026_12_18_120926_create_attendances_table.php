<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('training_sessions')->cascadeOnDelete();
            $table->foreignId('rfid_card_id')->nullable()->constrained('rfid_cards')->nullOnDelete();
            $table->foreignId('session_batch_id')->constrained('session_batches');
            $table->date('attendance_date');
            $table->time('attendance_time');
            $table->foreignId('recorded_by')->constrained('users');
            $table->string('source', 20);
            $table->timestamps();

            $table->unique(['admission_id', 'attendance_date']);
            $table->index(['session_id', 'attendance_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
