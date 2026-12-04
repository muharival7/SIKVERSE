<?php

namespace App\Enums;

enum SantriImportStatus: string
{
    case Menunggu = 'menunggu';
    case Diproses = 'diproses';
    case Berhasil = 'berhasil';
    case Gagal = 'gagal';

    public function label(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu',
            self::Diproses => 'Diproses',
            self::Berhasil => 'Berhasil',
            self::Gagal => 'Gagal',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Menunggu => 'text-bg-secondary',
            self::Diproses => 'text-bg-info',
            self::Berhasil => 'text-bg-success',
            self::Gagal => 'text-bg-danger',
        };
    }

    public function isFinished(): bool
    {
        return in_array($this, [self::Berhasil, self::Gagal], true);
    }
}
