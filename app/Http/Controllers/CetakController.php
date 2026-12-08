<?php

namespace App\Http\Controllers;

use App\Services\Cetak\DokumenCetak;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prints one document as a PDF from its template, for the proposal, review or call it belongs to.
 */
class CetakController extends Controller
{
    public function show(Request $request, string $kode, int $id, DokumenCetak $dokumen): Response
    {
        $subjek = $dokumen->cariSubjek($kode, $id);
        abort_unless($dokumen->boleh($request->user(), $subjek), 403);
        abort_unless($dokumen->tersedia($kode, $subjek), 404);

        return $dokumen->pdf($kode, $subjek, unduh: $request->boolean('unduh'));
    }
}
