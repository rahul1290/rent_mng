<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMonthlyBillsTable extends Migration
{
    public function up()
    {
        Schema::create('monthly_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('property_id')->constrained('properties')->onDelete('cascade');
            $table->foreignId('room_id')->constrained('rooms')->onDelete('restrict');
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('restrict');
            $table->foreignId('tenancy_id')->constrained('tenancies')->onDelete('restrict');
            $table->string('bill_number', 50)->unique();
            $table->unsignedTinyInteger('billing_month');
            $table->unsignedSmallInteger('billing_year');
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('rent_amount', 12, 2)->default(0);
            $table->decimal('electricity_previous_reading', 12, 2)->nullable();
            $table->decimal('electricity_current_reading', 12, 2)->nullable();
            $table->decimal('electricity_units', 12, 2)->default(0);
            $table->decimal('electricity_rate', 10, 2)->default(0);
            $table->decimal('electricity_amount', 12, 2)->default(0);
            $table->decimal('other_charges', 12, 2)->default(0);
            $table->decimal('previous_outstanding', 12, 2)->default(0);
            $table->decimal('advance_adjusted', 12, 2)->default(0);
            $table->decimal('credits_amount', 12, 2)->default(0);
            $table->decimal('total_payable', 12, 2)->default(0);
            $table->decimal('rent_paid', 12, 2)->default(0);
            $table->decimal('electricity_paid', 12, 2)->default(0);
            $table->decimal('other_paid', 12, 2)->default(0);
            $table->decimal('total_paid', 12, 2)->default(0);
            $table->decimal('remaining_balance', 12, 2)->default(0);
            $table->enum('status', ['draft', 'finalized', 'partially_paid', 'paid', 'cancelled'])->default('draft');
            $table->timestamp('generated_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenancy_id', 'billing_year', 'billing_month'], 'uniq_tenancy_month_bill');
            $table->index(['owner_id', 'billing_year', 'billing_month']);
            $table->index(['room_id', 'billing_year', 'billing_month']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('monthly_bills');
    }
}
