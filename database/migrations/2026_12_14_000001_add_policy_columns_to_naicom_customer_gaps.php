<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('naicom_customer_gaps', function (Blueprint $table) {
            $table->unsignedInteger('policies')->default(0)->index();
            $table->string('classes', 500)->default('');   // ",Motor,Fire,"
        });
    }

    public function down(): void
    {
        Schema::table('naicom_customer_gaps', function (Blueprint $table) {
            $table->dropIndex(['policies']);
            $table->dropColumn(['policies', 'classes']);
        });
    }
};
