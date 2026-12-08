<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 64)->nullable()->index();
            $table->string('email_type', 64)->index();
            $table->string('recipient_email', 255)->index();
            $table->string('subject', 255)->nullable();
            $table->string('tracking_number', 100)->nullable();
            $table->string('courier_status', 100)->nullable();
            $table->string('status', 32)->default('pending'); // sending, sent, failed
            $table->unsignedInteger('attempts')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['order_number', 'email_type'], 'email_logs_order_type_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('email_logs');
    }
};
