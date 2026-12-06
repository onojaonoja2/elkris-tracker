<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_fingerprints', function (Blueprint $table) {
            $table->id();
            $table->morphs('documentable');
            $table->string('document_kind', 50);
            $table->foreignId('owner_id')->index();
            $table->foreignId('uploaded_by')->nullable()->index();
            $table->string('disk', 50)->default('s3');
            $table->string('path', 1024);
            $table->string('original_name')->nullable();
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->char('sha256', 64);
            $table->boolean('is_legacy')->default(false);
            $table->string('duplicate_key', 100)->nullable()->unique();
            $table->foreignId('legacy_approved_by')->nullable()->index();
            $table->timestamp('legacy_approved_at')->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'sha256']);
            $table->index(['document_kind']);
            $table->index(['is_legacy', 'legacy_approved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_fingerprints');
    }
};
