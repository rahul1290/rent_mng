<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBillAdjustmentsTable extends Migration
{
    public function up()
    {
        Schema::create('bill_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monthly_bill_id')->constrained('monthly_bills')->onDelete('cascade');
            $table->enum('adjustment_type', ['credit', 'debit', 'waiver', 'correction']);
            $table->enum('component', ['rent', 'electricity', 'other']);
            $table->decimal('amount', 12, 2);
            $table->text('reason');
            $table->foreignId('created_by')->constrained('users')->onDelete('restrict');
            $table->timestamps();

            $table->index(['monthly_bill_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('bill_adjustments');
    }
}
