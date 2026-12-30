<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mini_popups', function (Blueprint $table): void {
            $table->date('valid_start_date')->nullable()->after('is_active');
            $table->date('valid_end_date')->nullable()->after('valid_start_date');
        });
    }

    public function down(): void
    {
        Schema::table('mini_popups', function (Blueprint $table): void {
            $table->dropColumn(['valid_start_date', 'valid_end_date']);
        });
    }
};
