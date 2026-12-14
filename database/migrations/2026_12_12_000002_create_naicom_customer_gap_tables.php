<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Snapshot of Elite customers that NAICOM would reject. Rebuilt by naicom:refresh-data-gaps.
        Schema::create('naicom_customer_gaps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('partner_id')->unique(); // Elite res_partner.id
            $table->string('client_type', 1);
            $table->string('name', 255)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('missing', 255);                     // ",nin,birthday,"
            $table->unsignedInteger('vehicles')->default(0);
            $table->date('next_expiry')->nullable();
            $table->timestamp('refreshed_at');

            $table->index('vehicles');
        });

        Schema::create('pii_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);                       // reveal, export
            $table->unsignedBigInteger('partner_id')->nullable();
            $table->unsignedInteger('records')->default(1);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pii_access_logs');
        Schema::dropIfExists('naicom_customer_gaps');
    }
};
