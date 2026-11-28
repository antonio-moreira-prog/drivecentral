<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Enquanto não existir administrador, toda navegação vai para /setup.
 */
class EnsureSetupIsComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('setup', 'health/*', 'up') || $this->hasAdmin()) {
            return $next($request);
        }

        return $request->expectsJson()
            ? response()->json(['message' => 'Configuração inicial pendente.'], 409)
            : redirect()->route('setup');
    }

    private function hasAdmin(): bool
    {
        try {
            // Uma vez criado, o admin não some: cache só do resultado positivo.
            if (Cache::get('drivecentral:has-admin') === true) {
                return true;
            }

            $exists = User::query()->exists();

            if ($exists) {
                Cache::forever('drivecentral:has-admin', true);
            }

            return $exists;
        } catch (Throwable) {
            return false;
        }
    }
}
