<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTenanciesTable extends Migration
{
    public function up()
    {
        Schema::create('tenancies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('property_id')->constrained('properties')->onDelete('cascade');
            $table->foreignId('room_id')->constrained('rooms')->onDelete('restrict');
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('restrict');
            $table->date('move_in_date');
            $table->date('move_out_date')->nullable();
            $table->decimal('monthly_rent', 12, 2);
            $table->decimal('security_deposit', 12, 2)->default(0);
            $table->decimal('opening_meter_reading', 12, 2)->default(0);
            $table->decimal('closing_meter_reading', 12, 2)->nullable();
            $table->boolean('proration_enabled')->default(false);
            $table->json('billing_rules')->nullable();
            $table->enum('status', ['active', 'moved_out', 'cancelled'])->default('active');
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['room_id', 'status']);
            $table->index(['tenant_id', 'status']);
            $table->index(['owner_id', 'status']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('tenancies');
    }
}
