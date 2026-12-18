<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rfid_cards', function (Blueprint $table) {
            $table->id();
            $table->string('card_number', 100)->unique();
            $table->string('status', 30);
            $table->foreignId('admission_id')->nullable()->constrained('admissions')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('rfid_card_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfid_card_id')->constrained('rfid_cards')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->string('action', 30);
            $table->foreignId('admission_id')->nullable()->constrained('admissions')->nullOnDelete();
            $table->string('person_name')->nullable();
            $table->string('session_name')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('admissions', function (Blueprint $table) {
            $table->dropUnique(['session_id', 'rfid_code']);
            $table->dropColumn('rfid_code');
            $table->foreignId('rfid_card_id')->nullable()->unique()->after('pin_code')->constrained('rfid_cards')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('admissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rfid_card_id');
            $table->string('rfid_code')->default('');
            $table->unique(['session_id', 'rfid_code']);
        });

        Schema::dropIfExists('rfid_card_histories');
        Schema::dropIfExists('rfid_cards');
    }
};
