<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Readiness usada pelo launcher e pelo healthcheck do Docker.
 * Não expõe versões, caminhos nem segredos.
 */
class HealthController extends Controller
{
    public function ready(): JsonResponse
    {
        $checks = [
            'database' => $this->check(fn () => DB::select('select 1') !== []),
            'migrations' => $this->check(fn () => Schema::hasTable('stored_files')),
            'cache' => $this->check(function () {
                Cache::put('drivecentral:health', '1', 10);

                return Cache::get('drivecentral:health') === '1';
            }),
            'staging' => $this->check(function () {
                $dir = (string) config('drivecentral.uploads.staging_path');

                return (is_dir($dir) || @mkdir($dir, 0700, true)) && is_writable($dir);
            }),
            'rclone' => $this->check(fn () => is_dir(dirname((string) config('drivecentral.rclone.config')))
                && is_writable(dirname((string) config('drivecentral.rclone.config')))),
        ];

        $ok = ! in_array(false, $checks, true);

        return response()->json(['status' => $ok ? 'ok' : 'starting', 'checks' => $checks], $ok ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }

    private function check(callable $probe): bool
    {
        try {
            return (bool) $probe();
        } catch (Throwable) {
            return false;
        }
    }
}
