<?php

use App\Enums\RuangBelajar;

test('daftar ruang belajar memuat enam seri c, tiga seri j, dan aula', function () {
    $options = RuangBelajar::options();

    expect(array_keys($options))->toBe([
        'C.1.01.I',
        'C.1.02.I',
        'C.1.06.I',
        'C.1.07.I',
        'C.1.08.I',
        'C.1.09.I',
        'J.2.02.I',
        'J.2.03.I',
        'J.2.04.I',
        'Aula',
    ])->and($options['C.1.01.I'])->toBe("C.1.01.I — Imam Al Asma'i")
        ->and($options['J.2.02.I'])->toBe('J.2.02.I — Imam Ibnu Haitsam')
        ->and($options['Aula'])->toBe('Aula');
});

test('label nilai lama yang tidak ada di daftar tetap ditampilkan apa adanya', function () {
    expect(RuangBelajar::labelFor('Kelas'))->toBe('Kelas')
        ->and(RuangBelajar::labelFor('C.1.09.I'))->toBe('C.1.09.I — Imam Umar Kayyam');
});
