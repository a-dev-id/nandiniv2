<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Additive only: existing vouchers keep their validity_type and therefore stay Standard.
        Schema::table('vouchers', function (Blueprint $table): void {
            $table->date('booking_start_date')->nullable()->after('fixed_valid_until');
            $table->date('booking_expiry_date')->nullable()->after('booking_start_date');
            $table->date('stay_start_date')->nullable()->after('booking_expiry_date');
            $table->date('stay_end_date')->nullable()->after('stay_start_date');
            $table->unsignedSmallInteger('minimum_stay_nights')->nullable()->after('stay_end_date');
            $table->date('sales_close_date')->nullable()->after('minimum_stay_nights');
            $table->timestamp('auto_expired_at')->nullable()->after('is_active');
            $table->string('deactivation_reason', 20)->nullable()->after('auto_expired_at');

            $table->index(['validity_type', 'is_active', 'booking_expiry_date'], 'vouchers_expiration_index');
        });

        Schema::table('voucher_redemptions', function (Blueprint $table): void {
            $table->date('check_in_date')->nullable()->after('reference_number');
            $table->date('check_out_date')->nullable()->after('check_in_date');
        });
    }

    public function down(): void
    {
        Schema::table('voucher_redemptions', function (Blueprint $table): void {
            $table->dropColumn(['check_in_date', 'check_out_date']);
        });

        Schema::table('vouchers', function (Blueprint $table): void {
            $table->dropIndex('vouchers_expiration_index');
            $table->dropColumn([
                'booking_start_date',
                'booking_expiry_date',
                'stay_start_date',
                'stay_end_date',
                'minimum_stay_nights',
                'sales_close_date',
                'auto_expired_at',
                'deactivation_reason',
            ]);
        });
    }
};
