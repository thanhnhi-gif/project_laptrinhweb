<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doc_versions', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('document_id')
                ->constrained('doc_documents')
                ->cascadeOnDelete();

            $table->unsignedInteger('version_number');
            $table->string('private_storage_uri', 500);
            $table->char('file_hash_sha256', 64);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size_bytes');
            $table->string('change_reason', 500);


            $table->string('parse_status', 30)->default('RECEIVING');
            $table->longText('markdown_content')->nullable();
            $table->string('parser_warning', 500)->nullable();
            $table->text('metadata_json')->nullable();

            $table->string('idempotency_key', 100);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->foreign('created_by', 'fk_doc_versions_created_by')
                ->references('id')
                ->on('users')
                ->noActionOnDelete();

            $table->unique(['document_id', 'version_number'], 'uq_doc_versions_doc_ver');
            $table->unique(['document_id', 'idempotency_key'], 'uq_doc_versions_doc_idem');
            $table->index(['document_id', 'parse_status'], 'idx_doc_versions_doc_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doc_versions');
    }
};