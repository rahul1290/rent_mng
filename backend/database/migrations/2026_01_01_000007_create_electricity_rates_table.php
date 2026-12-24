<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateElectricityRatesTable extends Migration
{
    public function up()
    {
        Schema::create('electricity_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('property_id')->nullable()->constrained('properties')->onDelete('cascade');
            $table->foreignId('room_id')->nullable()->constrained('rooms')->onDelete('cascade');
            $table->decimal('rate_per_unit', 10, 2);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'effective_from']);
            $table->index(['property_id', 'room_id', 'effective_from']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('electricity_rates');
    }
}
