<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * LPPM's own wording for each printed document. A document without a row
     * here prints from the built-in template.
     */
    public function up(): void
    {
        Schema::create('templat_cetak', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 40)->unique();
            $table->longText('isi');
            $table->string('ukuran_kertas', 10)->default('a4');
            $table->string('orientasi', 10)->default('portrait');
            $table->foreignId('diubah_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('templat_cetak');
    }
};
