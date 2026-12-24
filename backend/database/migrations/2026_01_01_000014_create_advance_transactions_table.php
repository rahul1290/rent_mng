<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAdvanceTransactionsTable extends Migration
{
    public function up()
    {
        Schema::create('advance_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('restrict');
            $table->foreignId('tenancy_id')->nullable()->constrained('tenancies')->onDelete('restrict');
            $table->foreignId('monthly_bill_id')->nullable()->constrained('monthly_bills')->onDelete('restrict');
            $table->foreignId('payment_id')->nullable()->constrained('payments')->onDelete('restrict');
            $table->enum('transaction_type', ['received', 'adjusted', 'refunded', 'transferred', 'reversed']);
            $table->enum('direction', ['credit', 'debit']);
            $table->decimal('amount', 12, 2);
            $table->decimal('balance_after', 12, 2);
            $table->date('transaction_date');
            $table->string('payment_mode', 50)->nullable();
            $table->string('reference', 100)->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->constrained('users')->onDelete('restrict');
            $table->timestamps();

            $table->index(['tenant_id', 'id']);
            $table->index(['owner_id', 'transaction_date']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('advance_transactions');
    }
}
