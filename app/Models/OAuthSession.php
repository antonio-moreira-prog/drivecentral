<?php

namespace App\Models;

use App\Enums\OAuthStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma tentativa de conectar conta Google via `rclone config create`.
 *
 * @property string $id
 * @property string $remote_name
 * @property string|null $label
 * @property OAuthStatus $status
 * @property string|null $auth_url
 * @property string|null $error
 * @property int|null $google_account_id
 * @property int|null $target_account_id
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class OAuthSession extends Model
{
    use HasUuids;

    protected $table = 'oauth_sessions';

    protected $fillable = ['remote_name', 'label', 'status', 'auth_url', 'error', 'google_account_id', 'target_account_id', 'expires_at'];

    protected function casts(): array
    {
        return [
            'status' => OAuthStatus::class,
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<GoogleAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(GoogleAccount::class, 'google_account_id');
    }

    /**
     * Conta existente sendo reautorizada (modo "Reconectar").
     *
     * @return BelongsTo<GoogleAccount, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(GoogleAccount::class, 'target_account_id');
    }

    public function isReconnect(): bool
    {
        return $this->target_account_id !== null;
    }

    public function isCancelled(): bool
    {
        return $this->fresh()?->status === OAuthStatus::Cancelled;
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'auth_url' => $this->status === OAuthStatus::WaitingUser ? $this->auth_url : null,
            'error' => $this->error,
            'account_id' => $this->google_account_id,
            'reconnect' => $this->isReconnect(),
            'expires_at' => $this->expires_at->toIso8601String(),
        ];
    }
}
