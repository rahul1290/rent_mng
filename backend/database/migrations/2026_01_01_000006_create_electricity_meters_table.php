<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateElectricityMetersTable extends Migration
{
    public function up()
    {
        Schema::create('electricity_meters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->onDelete('cascade');
            $table->foreignId('room_id')->nullable()->constrained('rooms')->onDelete('restrict');
            $table->string('meter_number', 100);
            $table->enum('meter_type', ['single_phase', 'three_phase', 'sub_meter', 'smart_meter'])->default('sub_meter');
            $table->date('installation_date')->nullable();
            $table->decimal('initial_reading', 12, 2)->default(0);
            $table->enum('status', ['active', 'inactive', 'replaced', 'faulty'])->default('active');
            $table->decimal('default_rate', 10, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'meter_number']);
            $table->index(['room_id', 'status']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('electricity_meters');
    }
}
