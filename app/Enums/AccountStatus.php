<?php

namespace App\Enums;

enum AccountStatus: string
{
    case Connected = 'connected';

    /** Rclone não conseguiu acessar a conta (token revogado, rede, etc.). */
    case Error = 'error';
}
