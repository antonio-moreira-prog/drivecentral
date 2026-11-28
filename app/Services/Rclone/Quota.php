<?php

namespace App\Services\Rclone;

/**
 * Resultado de `rclone about remote: --json`.
 *
 * Observação: no Google, a cota é compartilhada entre Drive, Gmail e Fotos;
 * `used` inclui tudo isso, não só o Drive Central.
 */
final readonly class Quota
{
    public function __construct(
        public ?int $total,
        public ?int $used,
        public ?int $free,
        public ?int $trashed,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromAboutJson(array $data): self
    {
        $int = static fn (string $key): ?int => isset($data[$key]) && is_numeric($data[$key]) ? max(0, (int) $data[$key]) : null;

        $total = $int('total');
        $used = $int('used');
        $free = $int('free');

        if ($free === null && $total !== null && $used !== null) {
            $free = max(0, $total - $used);
        }

        return new self($total, $used, $free, $int('trashed'));
    }
}
