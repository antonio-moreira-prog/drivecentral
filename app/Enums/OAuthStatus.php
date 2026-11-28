<?php

namespace App\Enums;

enum OAuthStatus: string
{
    case Starting = 'starting';
    case WaitingUser = 'waiting_user';
    case Verifying = 'verifying';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function isActive(): bool
    {
        return in_array($this, [self::Starting, self::WaitingUser, self::Verifying], true);
    }

    /**
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return [self::Starting->value, self::WaitingUser->value, self::Verifying->value];
    }
}
