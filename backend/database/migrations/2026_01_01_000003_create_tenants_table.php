<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTenantsTable extends Migration
{
    public function up()
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->onDelete('cascade');
            $table->string('full_name');
            $table->string('mobile', 20);
            $table->string('alternate_mobile', 20)->nullable();
            $table->string('email')->nullable();
            $table->text('permanent_address')->nullable();
            $table->text('aadhaar_encrypted')->nullable();
            $table->string('aadhaar_last4', 4)->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_mobile', 20)->nullable();
            $table->string('profile_photo_path')->nullable();
            $table->text('remarks')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['owner_id', 'mobile']);
            $table->index(['owner_id', 'full_name']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('tenants');
    }
}
