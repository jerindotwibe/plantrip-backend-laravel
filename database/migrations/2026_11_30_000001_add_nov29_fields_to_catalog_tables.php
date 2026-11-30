<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Add fields introduced by Akhil's Nov 29 frontend update.
 *
 * day_tours   → child_price, addons
 * tour_packages → child_price, inclusions, exclusions, description (already exists via Nov-09), is_featured (already in Oct-27)
 * transfers   → child_price, vehicle_options, features, pickup_points, is_featured
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── day_tours ──────────────────────────────────────────────────────────
        Schema::table('day_tours', function (Blueprint $table) {
            // child_price: optional per-person child rate
            $table->decimal('child_price', 10, 2)->nullable()->after('price');

            // addons: [{id, label, price}] – optional paid extras selectable at booking
            $table->json('addons')->nullable()->after('itinerary');

            // is_featured was added in Oct-27 migration; guard with hasColumn
        });

        // ── tour_packages ──────────────────────────────────────────────────────
        Schema::table('tour_packages', function (Blueprint $table) {
            // child_price
            if (!Schema::hasColumn('tour_packages', 'child_price')) {
                $table->decimal('child_price', 10, 2)->nullable()->after('price');
            }

            // inclusions / exclusions (detailed tab lists, separate from quick "includes" chips)
            if (!Schema::hasColumn('tour_packages', 'inclusions')) {
                $table->json('inclusions')->nullable()->after('highlights');
            }
            if (!Schema::hasColumn('tour_packages', 'exclusions')) {
                $table->json('exclusions')->nullable()->after('inclusions');
            }
        });

        // ── transfers ──────────────────────────────────────────────────────────
        Schema::table('transfers', function (Blueprint $table) {
            // child_price
            if (!Schema::hasColumn('transfers', 'child_price')) {
                $table->decimal('child_price', 10, 2)->nullable()->after('price');
            }

            // vehicle_options: [{name, capacity, extra_price}] replaces simple vehicles array
            if (!Schema::hasColumn('transfers', 'vehicle_options')) {
                $table->json('vehicle_options')->nullable()->after('vehicles');
            }

            // features: route highlight list (e.g. "Private AC Vehicle")
            if (!Schema::hasColumn('transfers', 'features')) {
                $table->json('features')->nullable()->after('vehicle_options');
            }

            // pickup_points: optional custom pick-up locations list
            if (!Schema::hasColumn('transfers', 'pickup_points')) {
                $table->json('pickup_points')->nullable()->after('features');
            }

            // is_featured (like tours/packages)
            if (!Schema::hasColumn('transfers', 'is_featured')) {
                $table->boolean('is_featured')->default(false)->after('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('day_tours', function (Blueprint $table) {
            $table->dropColumn(['child_price', 'addons']);
        });

        Schema::table('tour_packages', function (Blueprint $table) {
            $cols = [];
            foreach (['child_price', 'inclusions', 'exclusions'] as $col) {
                if (Schema::hasColumn('tour_packages', $col)) {
                    $cols[] = $col;
                }
            }
            if ($cols) $table->dropColumn($cols);
        });

        Schema::table('transfers', function (Blueprint $table) {
            $cols = [];
            foreach (['child_price', 'vehicle_options', 'features', 'pickup_points', 'is_featured'] as $col) {
                if (Schema::hasColumn('transfers', $col)) {
                    $cols[] = $col;
                }
            }
            if ($cols) $table->dropColumn($cols);
        });
    }
};
