<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMeterEventsTable extends Migration
{
    public function up()
    {
        Schema::create('meter_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meter_id')->constrained('electricity_meters')->onDelete('cascade');
            $table->foreignId('room_id')->nullable()->constrained('rooms')->onDelete('set null');
            $table->enum('event_type', ['installed', 'replaced', 'reset', 'repaired', 'decommissioned']);
            $table->date('event_date');
            $table->string('old_meter_number', 100)->nullable();
            $table->string('new_meter_number', 100)->nullable();
            $table->decimal('final_old_reading', 12, 2)->nullable();
            $table->decimal('initial_new_reading', 12, 2)->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->onDelete('restrict');
            $table->timestamps();

            $table->index(['meter_id', 'event_date']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('meter_events');
    }
}
