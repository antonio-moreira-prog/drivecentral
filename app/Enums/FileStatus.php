<?php

namespace App\Enums;

enum FileStatus: string
{
    /** Recebendo partes do navegador (espaço já reservado na conta). */
    case Uploading = 'uploading';

    /** Arquivo completo no staging local, aguardando envio ao Google. */
    case Staged = 'staged';

    /** Rclone enviando ao Google Drive. */
    case Transferring = 'transferring';

    /** Disponível no Google Drive. */
    case Available = 'available';

    /** Falhou; o staging é mantido para nova tentativa. */
    case Failed = 'failed';

    /** Exclusão definitiva em andamento. */
    case Deleting = 'deleting';

    /**
     * Estados que ainda ocupam espaço reservado na conta escolhida.
     *
     * @return list<string>
     */
    public static function reserving(): array
    {
        return [self::Uploading->value, self::Staged->value, self::Transferring->value];
    }

    public function label(): string
    {
        return match ($this) {
            self::Uploading => 'Enviando',
            self::Staged => 'Na fila',
            self::Transferring => 'Enviando ao Google',
            self::Available => 'Disponível',
            self::Failed => 'Falhou',
            self::Deleting => 'Excluindo',
        };
    }
}
