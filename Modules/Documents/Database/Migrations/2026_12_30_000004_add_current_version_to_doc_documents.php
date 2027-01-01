<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doc_documents', function (Blueprint $table): void {
            $table->unsignedBigInteger('current_version_id')
                ->nullable()
                ->after('id');

            $table->index('current_version_id', 'idx_doc_documents_current_ver');

            $table->foreign('current_version_id', 'fk_doc_documents_current_ver')
                ->references('id')
                ->on('doc_versions')
                ->noActionOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('doc_documents', function (Blueprint $table): void {
            $table->dropForeign('fk_doc_documents_current_ver');
            $table->dropIndex('idx_doc_documents_current_ver');
            $table->dropColumn('current_version_id');
        });
    }
};