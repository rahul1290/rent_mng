<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBillItemsTable extends Migration
{
    public function up()
    {
        Schema::create('bill_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained('monthly_bills')->onDelete('cascade');
            $table->enum('item_type', ['rent', 'electricity', 'other_charge', 'credit', 'debit', 'advance_adjustment']);
            $table->string('description');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('unit_rate', 12, 2)->default(0);
            $table->decimal('amount', 12, 2);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->foreignId('meter_reading_id')->nullable()->constrained('meter_readings')->onDelete('set null');
            $table->timestamps();

            $table->index(['bill_id', 'item_type']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('bill_items');
    }
}
