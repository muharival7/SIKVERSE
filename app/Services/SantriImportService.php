<?php

namespace App\Services;

use App\Models\Kelompok;
use App\Models\PeriodeSik;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SantriImportService
{
    /**
     * @param  array<mixed>  $corrections
     * @param  list<array<string, mixed>>  $rows
     * @return array<int, array{kelompok: string}>
     */
    public function normalizeCorrections(array $corrections, array $rows): array
    {
        $normalized = [];

        foreach ($corrections as $index => $fields) {
            $indexString = (string) $index;

            if (! ctype_digit($indexString) || ! array_key_exists((int) $index, $rows)) {
                throw ValidationException::withMessages([
                    'corrections' => 'Pilihan data pratinjau tidak cocok dengan file yang sedang diproses. Muat ulang pratinjau.',
                ]);
            }

            $groupId = trim((string) ($fields['kelompok'] ?? ''));

            if ($groupId === '') {
                continue;
            }

            $normalized[(int) $index] = ['kelompok' => $groupId];
        }

        return $normalized;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, array{kelompok: string}>  $corrections
     * @return list<array<string, mixed>>
     */
    public function applyCorrections(array $rows, array $corrections): array
    {
        foreach ($corrections as $index => $fields) {
            if (array_key_exists($index, $rows)) {
                $rows[$index]['selected_kelompok_id'] = $fields['kelompok'];
            }
        }

        return $rows;
    }

    /**
     * @param  list<array{row: int, sheet: string, nomor_induk: string, nama: string, program_studi: string, kelompok: string, periode: string, status: string, email: string}>  $rows
     * @return array{rows: list<array{row: int, sheet: string, category: string, reasons: list<string>, data: array<string, mixed>}>, valid: int, invalid: int, duplicate: int, total: int}
     */
    public function analyze(array $rows, ?int $selectedPeriodId = null): array
    {
        $activePeriods = PeriodeSik::query()->where('status', 'Aktif')->get();
        $periodsByName = $activePeriods->keyBy(fn (PeriodeSik $period): string => $this->normalizePeriodLookup($period->nama_periode));
        $selectedPeriod = $selectedPeriodId !== null
            ? $activePeriods->firstWhere('id', $selectedPeriodId)
            : null;
        $groups = Kelompok::query()
            ->whereIn('periode_sik_id', $activePeriods->pluck('id'))
            ->where('status', 'Aktif')
            ->get();
        $groupsByName = $groups->keyBy(fn (Kelompok $group): string => $group->periode_sik_id.'|'.$this->normalizeLookupValue($group->nama_kelompok));
        $groupsByPeriod = $groups->groupBy('periode_sik_id');
        $groupsByNameAcrossPeriods = Kelompok::query()->with('periode')->get()
            ->groupBy(fn (Kelompok $group): string => $this->normalizeLookupValue($group->nama_kelompok));
        $numbers = array_values(array_unique(array_filter(
            array_map(fn (array $row): string => trim($row['nomor_induk']), $rows),
            fn (string $number): bool => $number !== ''
        )));
        $emails = array_values(array_unique(array_filter(array_map(
            fn (array $row): string => trim($row['email']) !== '' ? mb_strtolower(trim($row['email'])) : (trim($row['nomor_induk']) !== '' ? mb_strtolower(trim($row['nomor_induk'])).'@sik.test' : ''),
            $rows
        ))));
        $existingNumbers = Santri::query()->whereIn('nomor_induk', $numbers)->pluck('nomor_induk')->mapWithKeys(fn (string $number): array => [$number => true]);
        $existingEmails = User::query()->whereIn('email', $emails)->pluck('email')->mapWithKeys(fn (string $email): array => [mb_strtolower($email) => true]);
        $seenNumbers = [];
        $seenEmails = [];
        $analyzedRows = [];
        $validCount = 0;
        $invalidCount = 0;
        $duplicateCount = 0;

        foreach ($rows as $row) {
            $number = trim((string) ($row['nomor_induk'] ?? ''));
            $email = mb_strtolower(trim((string) ($row['email'] ?? '')));
            $emailForAccount = $email !== '' ? $email : ($number !== '' ? mb_strtolower($number).'@sik.test' : '');
            $name = trim((string) ($row['nama'] ?? ''));
            $programStudy = trim((string) ($row['program_studi'] ?? ''));
            $groupName = trim((string) preg_replace('/\s+/', ' ', (string) ($row['kelompok'] ?? '')));
            $selectedGroupId = trim((string) ($row['selected_kelompok_id'] ?? ''));
            $statusFromFile = trim((string) ($row['status'] ?? ''));
            $status = $statusFromFile !== '' ? $statusFromFile : 'Aktif';
            $rowPeriod = trim((string) ($row['periode'] ?? ''));
            $metadataPeriod = trim((string) ($row['periode_metadata'] ?? ''));
            $periodSource = $rowPeriod !== '' ? $rowPeriod : $metadataPeriod;
            $periodName = $this->normalizePeriodLookup($periodSource);
            $period = $periodName !== '' ? $periodsByName->get($periodName) : null;

            if ($period === null && $rowPeriod === '' && $metadataPeriod === '' && $selectedPeriod !== null) {
                $period = $selectedPeriod;
            }

            $availableGroups = $period !== null
                ? $groupsByPeriod->get($period->id, collect())->sortBy('nama_kelompok')->values()
                : collect();
            $availableGroupsById = $availableGroups->keyBy('id');
            $reasons = [];
            $seenNumberRow = $number !== '' ? ($seenNumbers[$number] ?? null) : null;
            $nimDuplicate = $number !== '' && ($existingNumbers->has($number) || $seenNumberRow !== null);
            $emailDuplicate = $emailForAccount !== '' && ($existingEmails->has($emailForAccount) || isset($seenEmails[$emailForAccount]));
            $isDuplicate = $nimDuplicate || $emailDuplicate;
            $missingFields = [];

            if ($number === '') {
                $missingFields[] = 'NIM';
            } elseif (mb_strlen($number) > 255) {
                $reasons[] = 'NIM maksimal 255 karakter.';
            } elseif (preg_match('/^[0-9]+$/', $number) !== 1) {
                $reasons[] = 'NIM mengandung karakter selain angka.';
            }

            if ($name === '') {
                $missingFields[] = 'Nama santri';
            } elseif (mb_strlen($name) > 255) {
                $reasons[] = 'Nama santri maksimal 255 karakter.';
            }

            if (mb_strlen($programStudy) > 255) {
                $reasons[] = 'Program Studi maksimal 255 karakter.';
            }

            if ($groupName === '') {
                $missingFields[] = 'Kelompok';
            } elseif (mb_strlen($groupName) > 100) {
                $reasons[] = 'Nama kelompok maksimal 100 karakter.';
            }

            if ($period === null) {
                $missingFields[] = 'Periode';
                $reasons[] = 'Periode tidak ditemukan atau tidak aktif. Tulis semester dan tahun pada judul atau kolom periode, atau pilih periode import yang aktif pada formulir. Sistem tidak membuat periode baru otomatis.';
            }

            if (! in_array($status, ['Aktif', 'Tidak Aktif'], true)) {
                $reasons[] = 'Status harus Aktif atau Tidak Aktif.';
            }

            if ($email !== '' && (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255)) {
                $reasons[] = 'Alamat email tidak valid atau melebihi 255 karakter.';
            } elseif ($email === '' && config('sik.auth.require_email_verification')) {
                $missingFields[] = 'Email';
            }

            if ($missingFields !== []) {
                $reasons[] = 'Data wajib belum lengkap. Yang belum diisi: '.implode(', ', $missingFields).'.';
            }

            if ($selectedGroupId !== '') {
                if (ctype_digit($selectedGroupId) && $availableGroupsById->has((int) $selectedGroupId)) {
                    $group = $availableGroupsById->get((int) $selectedGroupId);
                } else {
                    $group = null;
                    $reasons[] = 'Kelompok yang dipilih tidak tersedia pada periode ini. Pilih kelompok lain lalu tekan Periksa ulang.';
                }
            } else {
                $group = $period !== null && $groupName !== ''
                    ? $groupsByName->get($period->id.'|'.$this->normalizeLookupValue($groupName))
                    : null;

                if ($group === null && $period !== null && $groupName !== '') {
                    $sameNameGroups = $groupsByNameAcrossPeriods->get($this->normalizeLookupValue($groupName), collect());
                    $inactiveInPeriod = $sameNameGroups->first(
                        fn (Kelompok $candidate): bool => (int) $candidate->periode_sik_id === (int) $period->id && $candidate->status !== 'Aktif'
                    );
                    $otherPeriod = $sameNameGroups->first(
                        fn (Kelompok $candidate): bool => (int) $candidate->periode_sik_id !== (int) $period->id
                    );

                    if ($inactiveInPeriod !== null) {
                        $reasons[] = "Kelompok tidak aktif. {$groupName} pada periode {$period->nama_periode} berstatus tidak aktif; pilih kelompok Aktif lalu tekan Periksa ulang.";
                    } elseif ($otherPeriod !== null) {
                        $reasons[] = "Kelompok tidak sesuai periode. {$groupName} termasuk periode {$otherPeriod->periode?->nama_periode}, bukan {$period->nama_periode}. Pilih kelompok pada periode yang benar.";
                    } else {
                        $reasons[] = "Kelompok tidak ditemukan. {$groupName} belum tersedia pada periode {$period->nama_periode}; pilih kelompok yang tersedia lalu tekan Periksa ulang.";
                    }
                }
            }

            if ($existingNumbers->has($number)) {
                $reasons[] = 'NIM sudah terdaftar.';
            } elseif ($seenNumberRow !== null) {
                $sameData = $seenNumberRow['name'] === $name
                    && $seenNumberRow['group'] === $this->normalizeLookupValue($groupName);

                $reasons[] = $sameData
                    ? "NIM duplikat di dalam file pada baris {$seenNumberRow['row']} dengan data identik. Hapus salah satu baris sebelum import."
                    : "NIM duplikat di dalam file pada baris {$seenNumberRow['row']} dengan data berbeda (nama/kelompok). Periksa kedua baris sebelum import.";
            }

            if ($emailDuplicate) {
                $reasons[] = 'Email sudah terdaftar.';
            }

            $category = $isDuplicate ? 'duplicate' : (count($reasons) > 0 ? 'invalid' : 'valid');

            if ($category === 'valid') {
                $validCount++;
            } elseif ($category === 'duplicate') {
                $duplicateCount++;
            } else {
                $invalidCount++;
            }

            if ($number !== '' && $seenNumberRow === null) {
                $seenNumbers[$number] = [
                    'row' => $row['row'],
                    'name' => $name,
                    'group' => $this->normalizeLookupValue($groupName),
                ];
            }

            if ($emailForAccount !== '') {
                $seenEmails[$emailForAccount] = true;
            }

            $analyzedRows[] = [
                'row' => $row['row'],
                'sheet' => $row['sheet'],
                'category' => $category,
                'reasons' => $reasons,
                'data' => [
                    'nomor_induk' => $number,
                    'nama' => $name,
                    'program_studi' => $programStudy,
                    'kelompok' => $group?->nama_kelompok ?? $groupName,
                    'kelompok_excel' => $groupName,
                    'kelompok_options' => $availableGroups->map(fn (Kelompok $option): array => [
                        'id' => (int) $option->id,
                        'nama' => $option->nama_kelompok,
                    ])->all(),
                    'selected_kelompok_id' => $selectedGroupId !== '' ? $selectedGroupId : (string) ($group?->id ?? ''),
                    'periode_label' => $period?->nama_periode ?? $periodSource,
                    'periode_sik_id' => $period?->id,
                    'status' => $status,
                    'status_defaulted' => $statusFromFile === '',
                    'email' => $email,
                    'email_akun' => $emailForAccount,
                    'existing_group_id' => $group?->id,
                ],
            ];
        }

        return [
            'rows' => $analyzedRows,
            'valid' => $validCount,
            'invalid' => $invalidCount,
            'duplicate' => $duplicateCount,
            'total' => count($analyzedRows),
        ];
    }

    /** @param list<array{nomor_induk: string, email: string, password: string}> $credentials */
    public function credentialsCsv(array $credentials): string
    {
        $stream = fopen('php://temp', 'w+b');

        if ($stream === false) {
            throw new RuntimeException('Daftar kredensial tidak dapat disiapkan.');
        }

        fputcsv($stream, ['NIM', 'Username/email', 'Password sementara'], ',', '"', '');

        foreach ($credentials as $credential) {
            $values = array_map($this->safeCsvValue(...), [
                $credential['nomor_induk'],
                $credential['email'],
                $credential['password'],
            ]);
            fputcsv($stream, $values, ',', '"', '');
        }

        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        if (! is_string($contents)) {
            throw new RuntimeException('Daftar kredensial tidak dapat dibaca.');
        }

        return $contents;
    }

    public function importStoragePath(int $userId, string $token): string
    {
        return 'imports/santri/'.$userId.'/'.$token.'.xlsx';
    }

    public function credentialsStoragePath(int $userId, string $token): string
    {
        return 'imports/santri-credentials/'.$userId.'/'.$token.'.csv';
    }

    public function normalizePeriodLookup(string $period): string
    {
        if (preg_match('/\b(ganjil|genap)\b.{0,80}?\b((?:19|20)\d{2})\b/ui', $period, $matches) === 1) {
            return mb_strtolower($matches[1]).'_'.$matches[2];
        }

        if (preg_match('/\b((?:19|20)\d{2})\b.{0,80}?\b(ganjil|genap)\b/ui', $period, $matches) === 1) {
            return mb_strtolower($matches[2]).'_'.$matches[1];
        }

        return $this->normalizeLookupValue($period);
    }

    public function normalizeLookupValue(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $value)));
    }

    private function safeCsvValue(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
