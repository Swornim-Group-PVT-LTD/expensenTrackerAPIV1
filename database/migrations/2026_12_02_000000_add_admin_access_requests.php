<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('access_role', 2)->nullable()->index();
        });

        Schema::create('admin_access_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->string('email');
            $table->char('otp_hash', 64)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('requested_at');
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_access_requests');
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['access_role']);
            $table->dropColumn('access_role');
        });
    }
};
