<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mini_popup_settings', function (Blueprint $table): void {
            $table->id();
            $table->decimal('slide_seconds', 4, 1)->default(6.5);
            $table->boolean('pause_on_hover')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mini_popup_settings');
    }
};
