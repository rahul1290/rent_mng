<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePaymentsTable extends Migration
{
    public function up()
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('property_id')->constrained('properties')->onDelete('cascade');
            $table->foreignId('room_id')->constrained('rooms')->onDelete('restrict');
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('restrict');
            $table->foreignId('tenancy_id')->nullable()->constrained('tenancies')->onDelete('restrict');
            $table->foreignId('monthly_bill_id')->nullable()->constrained('monthly_bills')->onDelete('restrict');
            $table->string('receipt_number', 50)->unique();
            $table->unsignedTinyInteger('billing_month')->nullable();
            $table->unsignedSmallInteger('billing_year')->nullable();
            $table->date('payment_date');
            $table->decimal('amount', 12, 2);
            $table->enum('category', ['rent', 'electricity', 'both', 'advance', 'other'])->default('both');
            $table->enum('payment_mode', ['cash', 'upi', 'bank_transfer', 'other'])->default('cash');
            $table->string('transaction_reference', 100)->nullable();
            $table->text('remarks')->nullable();
            $table->boolean('is_reversed')->default(false);
            $table->foreignId('reversal_of_id')->nullable()->constrained('payments')->onDelete('restrict');
            $table->foreignId('recorded_by')->constrained('users')->onDelete('restrict');
            $table->timestamps();

            $table->index(['owner_id', 'payment_date']);
            $table->index(['tenant_id', 'payment_date']);
            $table->index(['room_id', 'billing_year', 'billing_month']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('payments');
    }
}
