<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMeterReadingsTable extends Migration
{
    public function up()
    {
        Schema::create('meter_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meter_id')->constrained('electricity_meters')->onDelete('restrict');
            $table->foreignId('room_id')->constrained('rooms')->onDelete('restrict');
            $table->foreignId('tenancy_id')->nullable()->constrained('tenancies')->onDelete('restrict');
            $table->unsignedTinyInteger('billing_month');
            $table->unsignedSmallInteger('billing_year');
            $table->date('reading_date');
            $table->enum('reading_type', ['regular', 'opening', 'closing', 'correction', 'meter_reset'])->default('regular');
            $table->decimal('previous_reading', 12, 2);
            $table->decimal('current_reading', 12, 2);
            $table->decimal('units_consumed', 12, 2);
            $table->decimal('rate_per_unit', 10, 2);
            $table->decimal('total_amount', 12, 2);
            $table->string('photo_path')->nullable();
            $table->enum('status', ['approved', 'superseded', 'voided'])->default('approved');
            $table->boolean('is_high_consumption')->default(false);
            $table->foreignId('correction_of_id')->nullable()->constrained('meter_readings')->onDelete('set null');
            $table->text('correction_reason')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->onDelete('restrict');
            $table->timestamps();

            $table->index(['meter_id', 'billing_year', 'billing_month']);
            $table->index(['tenancy_id', 'billing_year', 'billing_month']);
            $table->index(['room_id', 'status']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('meter_readings');
    }
}
