<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A lecturer's SINTA figures now come from a crawl of the public profile,
     * the SINTA API, a copy of the page pasted by the lecturer, or the
     * lecturer's own entry, so each record says which
     * one and when. sinkron_terakhir_at stays the last request sent to SINTA,
     * which paces the monthly sync.
     */
    public function up(): void
    {
        Schema::table('dosen', function (Blueprint $table) {
            // crawling, api, tempel or manual, as in Dosen::SUMBER_METRIK.
            $table->string('sumber_metrik', 10)->nullable()->after('sitasi_scholar');
            $table->timestamp('metrik_diperbarui_at')->nullable()->after('sumber_metrik');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dosen', function (Blueprint $table) {
            $table->dropColumn(['sumber_metrik', 'metrik_diperbarui_at']);
        });
    }
};
