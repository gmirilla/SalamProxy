<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('naicom_code_maps', function (Blueprint $table) {
            $table->id();
            $table->string('list', 40);          // PRODUCT, NIGERIAN_STATES, GENDER, ...
            $table->string('local_value', 120);  // Elite value, e.g. product_code 010101
            $table->string('naicom_value', 120)->nullable(); // NAICOM code; null = needs review
            $table->string('local_label', 255)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['list', 'local_value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('naicom_code_maps');
    }
};
