<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Recuperação de acesso local (não há e-mail para "esqueci minha senha").
 * Exige acesso ao Docker deste computador, ou seja, ao próprio usuário do Windows.
 */
#[Signature('drivecentral:reset-password')]
#[Description('Define uma nova senha para o administrador do Drive Central')]
class ResetAdminPasswordCommand extends Command
{
    public function handle(): int
    {
        $user = User::query()->orderBy('id')->first();

        if (! $user) {
            $this->error('Nenhum administrador existe ainda. Abra o Drive Central para criar um.');

            return self::FAILURE;
        }

        $password = (string) $this->secret("Nova senha para {$user->email}");
        $confirmation = (string) $this->secret('Repita a nova senha');

        $validator = Validator::make(
            ['password' => $password, 'password_confirmation' => $confirmation],
            ['password' => ['required', 'confirmed', Password::defaults()]],
        );

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $user->forceFill([
            'password' => $password,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        // Encerra sessões existentes.
        DB::table('sessions')->where('user_id', $user->id)->delete();

        $this->info('Senha redefinida. A verificação em duas etapas foi desativada; reative-a nas configurações.');

        return self::SUCCESS;
    }
}
