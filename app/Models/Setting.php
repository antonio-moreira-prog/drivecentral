<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Configurações da aplicação. Valores são sempre criptografados com APP_KEY.
 *
 * @property string $key
 * @property string|null $value
 */
class Setting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];

    public static function get(string $key, ?string $default = null): ?string
    {
        $row = static::query()->find($key);

        if (! $row || $row->value === null) {
            return $default;
        }

        return Crypt::decryptString($row->value);
    }

    public static function put(string $key, ?string $value): void
    {
        if ($value === null || $value === '') {
            static::query()->whereKey($key)->delete();

            return;
        }

        static::query()->updateOrCreate(['key' => $key], ['value' => Crypt::encryptString($value)]);
    }
}
