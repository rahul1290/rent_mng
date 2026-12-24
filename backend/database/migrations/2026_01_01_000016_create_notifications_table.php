<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateNotificationsTable extends Migration
{
    public function up()
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->onDelete('set null');
            $table->enum('channel', ['whatsapp_link', 'whatsapp_cloud', 'in_app', 'email'])->default('whatsapp_link');
            $table->string('notification_type', 60);
            $table->string('recipient', 100);
            $table->text('message_body');
            $table->text('action_url')->nullable();
            $table->enum('status', ['prepared', 'sent', 'delivered', 'failed'])->default('prepared');
            $table->json('metadata')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'created_at']);
            $table->index(['tenant_id', 'notification_type']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('notifications');
    }
}
