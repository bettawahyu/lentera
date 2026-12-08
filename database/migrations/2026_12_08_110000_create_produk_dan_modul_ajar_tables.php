<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Products and prototypes, and teaching modules, each with their own menu
     * and the same one-step LPPM check as publications, HKI and patents.
     * Proposal outputs can point at them, and a new output type for each is added.
     */
    public function up(): void
    {
        Schema::create('produk', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 30);
            $table->string('judul', 500);
            $table->text('deskripsi')->nullable();
            $table->unsignedSmallInteger('tahun')->nullable();
            $table->unsignedTinyInteger('tkt')->nullable();
            $table->string('mitra_pengguna')->nullable();
            $table->string('url')->nullable();
            $table->string('status', 30)->default('pengembangan');
            $this->verifikasi($table);
            $table->index(['jenis', 'status']);
        });

        Schema::create('produk_pengembang', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produk_id')->constrained('produk')->cascadeOnDelete();
            $table->foreignId('dosen_id')->nullable()->constrained('dosen')->nullOnDelete();
            $table->string('nama');
            $table->string('afiliasi')->nullable();
            $table->unsignedTinyInteger('urutan');
            $table->timestamps();
            $table->unique(['produk_id', 'urutan']);
        });

        Schema::create('modul_ajar', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 30);
            $table->string('judul', 500);
            $table->string('mata_kuliah')->nullable();
            $table->unsignedSmallInteger('tahun')->nullable();
            $table->string('isbn', 30)->nullable();
            $table->string('penerbit')->nullable();
            $table->string('url')->nullable();
            $table->string('status', 30)->default('draft');
            $this->verifikasi($table);
            $table->index(['jenis', 'status']);
        });

        Schema::create('modul_ajar_penyusun', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modul_ajar_id')->constrained('modul_ajar')->cascadeOnDelete();
            $table->foreignId('dosen_id')->nullable()->constrained('dosen')->nullOnDelete();
            $table->string('nama');
            $table->string('afiliasi')->nullable();
            $table->unsignedTinyInteger('urutan');
            $table->timestamps();
            $table->unique(['modul_ajar_id', 'urutan']);
        });

        Schema::table('luaran', function (Blueprint $table) {
            $table->foreignId('produk_id')->nullable()->after('paten_id')->constrained('produk')->nullOnDelete();
            $table->foreignId('modul_ajar_id')->nullable()->after('produk_id')->constrained('modul_ajar')->nullOnDelete();
        });

        // Appropriate technology was an output type without a page to link to; it now links to products.
        DB::table('jenis_luaran')->where('kode', 'teknologi_tepat_guna')->whereNull('tautan_karya')->update(['tautan_karya' => 'produk']);
        $urutan = (int) DB::table('jenis_luaran')->max('urutan');
        foreach ([['produk_prototipe', 'Produk atau prototipe', 'produk'], ['modul_ajar', 'Modul ajar', 'modul']] as $i => [$kode, $nama, $tautan]) {
            if (! DB::table('jenis_luaran')->where('kode', $kode)->exists()) {
                DB::table('jenis_luaran')->insert([
                    'kode' => $kode, 'nama' => $nama, 'berlaku_untuk' => 'semua', 'tautan_karya' => $tautan,
                    'urutan' => $urutan + ($i + 1) * 10, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('jenis_luaran')->whereIn('kode', ['produk_prototipe', 'modul_ajar'])->whereNotExists(
            fn ($q) => $q->selectRaw('1')->from('luaran')->whereColumn('luaran.jenis', 'jenis_luaran.kode'))->delete();
        DB::table('jenis_luaran')->where('kode', 'teknologi_tepat_guna')->where('tautan_karya', 'produk')->update(['tautan_karya' => null]);
        DB::table('riwayat_kegiatan_luaran')->whereIn('jenis_karya', ['produk', 'modul'])->delete();

        Schema::table('luaran', function (Blueprint $table) {
            $table->dropConstrainedForeignId('modul_ajar_id');
            $table->dropConstrainedForeignId('produk_id');
        });
        Schema::dropIfExists('modul_ajar_penyusun');
        Schema::dropIfExists('modul_ajar');
        Schema::dropIfExists('produk_pengembang');
        Schema::dropIfExists('produk');
    }

    private function verifikasi(Blueprint $table): void
    {
        $table->foreignId('diinput_oleh')->nullable()->constrained('users')->nullOnDelete();
        $table->string('status_verifikasi', 20)->default('menunggu');
        $table->foreignId('diverifikasi_lppm_oleh')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamp('diverifikasi_lppm_at')->nullable();
        $table->text('catatan_verifikasi')->nullable();
        $table->timestamps();
        $table->softDeletes();
    }
};
