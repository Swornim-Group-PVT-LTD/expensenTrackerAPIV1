<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('email_template_settings', function (Blueprint $table) {
            $table->string('template_key', 50)->primary();
            $table->string('subject_template', 150);
            $table->text('intro');
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('invoice_email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_sn', 100)->index();
            $table->string('customerid')->index();
            $table->unsignedBigInteger('sender_user_id');
            $table->string('recipient');
            $table->string('cc')->nullable();
            $table->string('status', 20);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('invoice_email_logs');
        Schema::dropIfExists('email_template_settings');
    }
};
