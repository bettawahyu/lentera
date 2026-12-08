<?php

namespace App\Http\Middleware;

use App\Services\TugasBerkala;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets visits stand in for a cron job: once the page has gone out to the
 * visitor, the due recurring jobs are run (see TugasBerkala).
 */
class JalankanTugasBerkala
{
    public function __construct(private TugasBerkala $tugas) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! app()->runningUnitTests() && config('app.tugas_lewat_kunjungan', true)) {
            $this->tugas->setelahKunjungan();
        }
    }
}
