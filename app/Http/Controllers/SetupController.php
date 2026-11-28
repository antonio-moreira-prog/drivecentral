<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Assistente de primeiro acesso: cria o único administrador.
 * Fica indisponível assim que existir um usuário (sem cadastro público).
 */
class SetupController extends Controller
{
    public function show(): Response|RedirectResponse
    {
        if (User::query()->exists()) {
            return redirect()->route('login');
        }

        return Inertia::render('auth/Setup', [
            'passwordRules' => self::passwordRule()->toPasswordRulesString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', self::passwordRule()],
        ], [], [
            'name' => 'nome',
            'email' => 'e-mail',
            'password' => 'senha',
        ]);

        // Trava contra duas abas/requisições criando administradores ao mesmo tempo.
        $user = Cache::lock('drivecentral:setup', 10)->block(5, function () use ($data) {
            if (User::query()->exists()) {
                return null;
            }

            $user = new User([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'],
            ]);
            $user->email_verified_at = now();
            $user->save();

            return $user;
        });

        if (! $user) {
            return redirect()->route('login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Administrador criado. Agora conecte sua primeira conta Google.']);

        return redirect()->route('accounts.index');
    }

    public static function passwordRule(): Password
    {
        return Password::defaults();
    }
}
