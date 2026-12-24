<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePaymentAllocationsTable extends Migration
{
    public function up()
    {
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->onDelete('cascade');
            $table->foreignId('monthly_bill_id')->constrained('monthly_bills')->onDelete('restrict');
            $table->foreignId('bill_item_id')->nullable()->constrained('bill_items')->onDelete('set null');
            $table->enum('component', ['rent', 'electricity', 'other', 'previous_outstanding']);
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->index(['payment_id']);
            $table->index(['monthly_bill_id', 'component']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('payment_allocations');
    }
}
