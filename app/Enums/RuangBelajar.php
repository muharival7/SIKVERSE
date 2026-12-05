<?php

namespace App\Enums;

/**
 * Daftar ruang belajar resmi SIK beserta nama lokalnya.
 *
 * Sumber: JADWAL SIK GANJIL 2026 (Fakultas Sains dan Teknologi).
 * Data baru disimpan pada kolom pertemuan.ruang_belajar; kolom
 * kegiatan.jenis_kegiatan dipertahankan sebagai data historis.
 */
enum RuangBelajar: string
{
    case C101 = 'C.1.01.I';
    case C102 = 'C.1.02.I';
    case C106 = 'C.1.06.I';
    case C107 = 'C.1.07.I';
    case C108 = 'C.1.08.I';
    case C109 = 'C.1.09.I';
    case J202 = 'J.2.02.I';
    case J203 = 'J.2.03.I';
    case J204 = 'J.2.04.I';
    case Aula = 'Aula';

    public function label(): string
    {
        return match ($this) {
            self::C101 => 'C.1.01.I — Imam Al Asma\'i',
            self::C102 => 'C.1.02.I — Imam Al Khawarizmi',
            self::C106 => 'C.1.06.I — Imam Al Battani',
            self::C107 => 'C.1.07.I — Imam An Nayrizmi',
            self::C108 => 'C.1.08.I — Imam Al Zahrawi',
            self::C109 => 'C.1.09.I — Imam Umar Kayyam',
            self::J202 => 'J.2.02.I — Imam Ibnu Haitsam',
            self::J203 => 'J.2.03.I — Imam Al Biruni',
            self::J204 => 'J.2.04.I — Imam Ibnu Sina',
            self::Aula => 'Aula',
        };
    }

    /**
     * @return array<string, string> Kode ruang sebagai key, label sebagai value.
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $ruang) {
            $options[$ruang->value] = $ruang->label();
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $ruang): string => $ruang->value,
            self::cases()
        );
    }

    public static function labelFor(string $value): string
    {
        return self::tryFrom($value)?->label() ?? $value;
    }
}
