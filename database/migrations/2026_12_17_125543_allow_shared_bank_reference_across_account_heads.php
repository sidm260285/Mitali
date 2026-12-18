<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_transactions', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'transaction_id']);
            $table->unique(['user_id', 'account_head_id', 'transaction_id']);
        });
    }

    public function down(): void
    {
        Schema::table('cash_transactions', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'account_head_id', 'transaction_id']);
            $table->unique(['user_id', 'transaction_id']);
        });
    }
};
