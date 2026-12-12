<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('naicom_submissions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);                 // client, policy, receipt, claim ...
            $table->string('subject_table', 60)->nullable();   // Elite table, e.g. epgi_policy
            $table->unsignedBigInteger('subject_id')->nullable(); // Elite row id (never a FK: other DB)
            $table->string('reference', 120)->nullable();      // human ref, e.g. policy number
            $table->string('idempotency_key', 120)->unique();
            $table->string('status', 20)->default('pending');
            $table->string('method', 6);
            $table->string('endpoint', 255);
            $table->json('payload')->nullable();
            $table->json('response')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->boolean('dry_run')->default(false);
            $table->timestamps();

            $table->index(['status', 'type']);
            $table->index(['subject_table', 'subject_id']);
        });

        Schema::create('naicom_identifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained('naicom_submissions')->cascadeOnDelete();
            $table->string('kind', 40);        // regClientPin, regPolicyNo, regReceiptNo, regClaimNo
            $table->string('value', 120);
            $table->timestamps();

            $table->index(['kind', 'value']);
        });

        Schema::create('naicom_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained('naicom_submissions')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40);       // attempted, retried, pii_revealed
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('naicom_events');
        Schema::dropIfExists('naicom_identifiers');
        Schema::dropIfExists('naicom_submissions');
    }
};
