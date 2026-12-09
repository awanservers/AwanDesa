<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log', function (Blueprint $table): void {
            $table->id();
            // nullable + nullOnDelete: log tetap ada walau akunnya dihapus,
            // dan aksi sistem tanpa user tetap bisa dicatat.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Snapshot nama user saat aksi dicatat, agar atribusi tetap
            // terbaca setelah akunnya dihapus (user_id jadi null).
            $table->string('username')->nullable();
            $table->string('aksi', 50);
            $table->string('model_type');
            $table->unsignedBigInteger('model_id')->nullable();
            $table->json('perubahan')->nullable();
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            // Hanya created_at: audit log tidak pernah diubah.
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index(['model_type', 'model_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
    }
};
