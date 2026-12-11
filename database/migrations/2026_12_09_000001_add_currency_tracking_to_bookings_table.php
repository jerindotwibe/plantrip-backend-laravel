<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Add multi-currency tracking fields introduced for Akhil's Dec 9 update.
 *
 * bookings → exchange_rate, total_amount_usd, language
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            if (!Schema::hasColumn('bookings', 'exchange_rate')) {
                $table->decimal('exchange_rate', 12, 6)->default(1)->after('currency');
            }
            if (!Schema::hasColumn('bookings', 'total_amount_usd')) {
                $table->decimal('total_amount_usd', 10, 2)->nullable()->after('exchange_rate');
            }
            if (!Schema::hasColumn('bookings', 'language')) {
                $table->string('language', 15)->default('en')->after('total_amount_usd');
            }
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $cols = [];
            foreach (['exchange_rate', 'total_amount_usd', 'language'] as $col) {
                if (Schema::hasColumn('bookings', $col)) {
                    $cols[] = $col;
                }
            }
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
