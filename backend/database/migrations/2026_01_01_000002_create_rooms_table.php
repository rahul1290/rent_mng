<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRoomsTable extends Migration
{
    public function up()
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->onDelete('cascade');
            $table->string('room_number', 50);
            $table->string('floor_number', 50)->nullable();
            $table->text('description')->nullable();
            $table->decimal('monthly_rent', 12, 2);
            $table->decimal('default_electricity_rate', 10, 2)->nullable();
            $table->enum('status', ['occupied', 'vacant', 'maintenance', 'archived'])->default('vacant');
            $table->boolean('is_archived')->default(false);
            $table->timestamps();

            $table->unique(['property_id', 'room_number']);
            $table->index(['property_id', 'status']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('rooms');
    }
}
