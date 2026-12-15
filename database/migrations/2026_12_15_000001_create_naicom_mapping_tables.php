<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('naicom_mapping_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('payload_type', 40);                 // client (more later)
            $table->unsignedInteger('version');
            $table->string('status', 20)->default('draft');     // draft, pending, active, retired
            $table->json('definition');                         // list of field rows
            $table->text('note')->nullable();                   // last approval/rejection note
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['payload_type', 'version']);
            $table->index(['payload_type', 'status']);
        });

        Schema::create('naicom_mapping_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained('naicom_mapping_profiles')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40);                        // created, edited, submitted, approved, rejected, restored
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('naicom_submissions', function (Blueprint $table) {
            $table->unsignedInteger('mapping_version')->nullable()->after('dry_run'); // client mapping version used
        });
    }

    public function down(): void
    {
        Schema::table('naicom_submissions', function (Blueprint $table) {
            $table->dropColumn('mapping_version');
        });
        Schema::dropIfExists('naicom_mapping_events');
        Schema::dropIfExists('naicom_mapping_profiles');
    }
};
