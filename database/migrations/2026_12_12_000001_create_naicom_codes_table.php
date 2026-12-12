<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('naicom_codes', function (Blueprint $table) {
            $table->id();
            $table->string('list', 40);                 // COUNTRY, NIGERIAN_STATES, VEHICLE_BRAND ...
            $table->string('code', 40);
            $table->string('name', 255);
            $table->string('parent_code', 40)->nullable(); // make -> brand, model -> make, town -> state

            $table->index(['list', 'code']);
            $table->index(['list', 'parent_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('naicom_codes');
    }
};
