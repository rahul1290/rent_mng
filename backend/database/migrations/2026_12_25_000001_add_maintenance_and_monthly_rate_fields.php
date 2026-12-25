<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddMaintenanceAndMonthlyRateFields extends Migration
{
    public function up()
    {
        Schema::table('meter_readings', function (Blueprint $table) {
            $table->decimal('maintenance_amount', 12, 2)->default(0)->after('total_amount');
        });

        Schema::table('electricity_rates', function (Blueprint $table) {
            $table->unsignedTinyInteger('billing_month')->nullable()->after('effective_to');
            $table->unsignedSmallInteger('billing_year')->nullable()->after('billing_month');
            $table->index(['property_id', 'billing_year', 'billing_month'], 'idx_rates_prop_month');
        });
    }

    public function down()
    {
        Schema::table('meter_readings', function (Blueprint $table) {
            $table->dropColumn('maintenance_amount');
        });

        Schema::table('electricity_rates', function (Blueprint $table) {
            $table->dropIndex('idx_rates_prop_month');
            $table->dropColumn(['billing_month', 'billing_year']);
        });
    }
}
