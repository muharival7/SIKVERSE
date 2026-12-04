<?php

namespace App\Http\Controllers;

use App\Models\AbsensiDosen;
use App\Models\InfrastrukturSik;
use App\Models\PeriodeSik;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RekapAbsensiDosenController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->validateFilters($request);
        $period = $this->selectedPeriod($filters);
        $instructors = InfrastrukturSik::query()->with('user')->orderBy('nama')->get();

        if (! Schema::hasTable('absensi_dosen')) {
            return view('rekap-absensi-dosen.index', [
                'tableAvailable' => false,
                'filters' => $filters,
                'periods' => PeriodeSik::query()->orderByDesc('tanggal_mulai')->get(),
                'instructors' => $instructors,
                'activeInstructors' => $instructors->where('status', 'Aktif'),
            ]);
        }

        $profiles = $filters['infrastruktur_sik_id']
            ? $instructors->where('id', (int) $filters['infrastruktur_sik_id'])
            : $instructors;
        $summaryQuery = AbsensiDosen::query();
        $this->applyFilters($summaryQuery, $filters, $period);
        $summaries = $summaryQuery
            ->selectRaw('infrastruktur_sik_id, COUNT(*) as total_pertemuan')
            ->selectRaw("SUM(CASE WHEN status = 'Hadir' THEN 1 ELSE 0 END) as total_hadir")
            ->groupBy('infrastruktur_sik_id')
            ->get()
            ->keyBy('infrastruktur_sik_id');

        $profiles->each(function (InfrastrukturSik $profile) use ($summaries): void {
            $summary = $summaries->get($profile->id);
            $meetings = (int) ($summary?->total_pertemuan ?? 0);
            $present = (int) ($summary?->total_hadir ?? 0);

            $profile->setAttribute('attendance_meetings', $meetings);
            $profile->setAttribute('attendance_present', $present);
            $profile->setAttribute('attendance_absent', max(0, $meetings - $present));
            $profile->setAttribute('attendance_percentage', $meetings > 0 ? round(($present / $meetings) * 100, 1) : 0.0);
        });

        $totalMeetings = (int) $summaries->sum('total_pertemuan');
        $totalPresent = (int) $summaries->sum('total_hadir');
        $recordsQuery = AbsensiDosen::query()->with('instruktur.user');
        $this->applyFilters($recordsQuery, $filters, $period);

        return view('rekap-absensi-dosen.index', [
            'tableAvailable' => true,
            'filters' => $filters,
            'periods' => PeriodeSik::query()->orderByDesc('tanggal_mulai')->get(),
            'instructors' => $instructors,
            'activeInstructors' => $instructors->where('status', 'Aktif'),
            'profiles' => $profiles,
            'absensi' => $recordsQuery->latest('tanggal')->latest('id')->paginate(15)->withQueryString(),
            'totalMeetings' => $totalMeetings,
            'totalPresent' => $totalPresent,
            'totalAbsent' => max(0, $totalMeetings - $totalPresent),
            'attendancePercentage' => $totalMeetings > 0 ? round(($totalPresent / $totalMeetings) * 100, 1) : 0.0,
            'period' => $period,
        ]);
    }

    public function show(Request $request, InfrastrukturSik $infrastrukturSik): View
    {
        $filters = $this->validateFilters($request, false);
        $period = $this->selectedPeriod($filters);
        $query = AbsensiDosen::query()->where('infrastruktur_sik_id', $infrastrukturSik->id);
        $this->applyFilters($query, $filters, $period);

        if (! Schema::hasTable('absensi_dosen')) {
            return view('rekap-absensi-dosen.show', [
                'tableAvailable' => false,
                'instructor' => $infrastrukturSik->load('user'),
                'filters' => $filters,
                'periods' => PeriodeSik::query()->orderByDesc('tanggal_mulai')->get(),
            ]);
        }

        $summary = (clone $query)
            ->selectRaw('COUNT(*) as total_pertemuan')
            ->selectRaw("SUM(CASE WHEN status = 'Hadir' THEN 1 ELSE 0 END) as total_hadir")
            ->first();
        $meetings = (int) ($summary?->total_pertemuan ?? 0);
        $present = (int) ($summary?->total_hadir ?? 0);

        return view('rekap-absensi-dosen.show', [
            'tableAvailable' => true,
            'instructor' => $infrastrukturSik->load('user'),
            'filters' => $filters,
            'periods' => PeriodeSik::query()->orderByDesc('tanggal_mulai')->get(),
            'absensi' => $query->with('pencatat')->latest('tanggal')->latest('id')->paginate(20)->withQueryString(),
            'totalMeetings' => $meetings,
            'totalPresent' => $present,
            'totalAbsent' => max(0, $meetings - $present),
            'attendancePercentage' => $meetings > 0 ? round(($present / $meetings) * 100, 1) : 0.0,
        ]);
    }

    public function export(Request $request): StreamedResponse|RedirectResponse
    {
        if (! Schema::hasTable('absensi_dosen')) {
            return redirect()->route('rekap-absensi-dosen.index')
                ->with('error', 'Rekap absensi belum tersedia sebelum migration absensi instruktur dijalankan.');
        }

        $filters = $this->validateFilters($request);
        $period = $this->selectedPeriod($filters);
        $instructor = $filters['infrastruktur_sik_id'] !== null
            ? InfrastrukturSik::query()->with('user')->find($filters['infrastruktur_sik_id'])
            : null;

        $query = AbsensiDosen::query()->with(['instruktur.user', 'pencatat']);
        $this->applyFilters($query, $filters, $period);
        $records = $query->orderBy('tanggal')->orderBy('infrastruktur_sik_id')->orderBy('id')->get();

        $spreadsheet = $this->buildExportSpreadsheet($records, $period, $instructor);
        $filename = $this->exportFilename($period, $instructor);

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->setPreCalculateFormulas(false);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0, no-store, private',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('absensi_dosen')) {
            return back()->with('error', 'Rekap absensi instruktur belum tersedia sebelum migration absensi instruktur dijalankan.');
        }

        $validated = $request->validate([
            'infrastruktur_sik_id' => [
                'required',
                Rule::exists('infrastruktur_siks', 'id')->where('status', 'Aktif'),
            ],
            'tanggal' => ['required', 'date'],
            'waktu_masuk' => ['nullable', 'date_format:H:i'],
            'waktu_pulang' => ['nullable', 'date_format:H:i', 'after_or_equal:waktu_masuk'],
            'status' => ['required', Rule::in(['Hadir', 'Izin', 'Sakit', 'Alpha'])],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $alreadyRecorded = AbsensiDosen::query()
            ->where('infrastruktur_sik_id', $validated['infrastruktur_sik_id'])
            ->whereDate('tanggal', $validated['tanggal'])
            ->exists();

        if ($alreadyRecorded) {
            return back()->withInput()->withErrors([
                'tanggal' => 'Absensi instruktur ini sudah dicatat untuk tanggal tersebut.',
            ]);
        }

        try {
            AbsensiDosen::create([
                ...$validated,
                'dicatat_oleh' => $request->user()->id,
            ]);
        } catch (QueryException) {
            return back()->withInput()->withErrors([
                'tanggal' => 'Absensi instruktur ini sudah tercatat. Muat ulang halaman lalu periksa rekapnya.',
            ]);
        }

        return redirect()->route('rekap-absensi-dosen.index', [
            'infrastruktur_sik_id' => $validated['infrastruktur_sik_id'],
        ])->with('success', 'Absensi instruktur berhasil dicatat.');
    }

    /** @return array{periode_sik_id: int|null, infrastruktur_sik_id: int|null} */
    private function validateFilters(Request $request, bool $includeInstructor = true): array
    {
        $rules = [
            'periode_sik_id' => ['nullable', 'integer', 'exists:periode_sik,id'],
        ];

        if ($includeInstructor) {
            $rules['infrastruktur_sik_id'] = ['nullable', 'integer', 'exists:infrastruktur_siks,id'];
        }

        $filters = $request->validate($rules);

        return [
            'periode_sik_id' => isset($filters['periode_sik_id']) ? (int) $filters['periode_sik_id'] : null,
            'infrastruktur_sik_id' => isset($filters['infrastruktur_sik_id']) ? (int) $filters['infrastruktur_sik_id'] : null,
        ];
    }

    /** @param array{periode_sik_id: int|null, infrastruktur_sik_id: int|null} $filters */
    private function selectedPeriod(array $filters): ?PeriodeSik
    {
        return $filters['periode_sik_id'] !== null
            ? PeriodeSik::query()->find($filters['periode_sik_id'])
            : null;
    }

    /** @param array{periode_sik_id: int|null, infrastruktur_sik_id: int|null} $filters */
    private function applyFilters(Builder $query, array $filters, ?PeriodeSik $period, ?int $instructorId = null): void
    {
        if ($period !== null) {
            // Absensi dosen dicatat berdasarkan tanggal; periode laporan memakai rentang tanggal periode.
            // Jika tanggal berada di luar rentang periode tetapi terkait relasi periode lain, tidak ada FK periode pada absensi_dosen.
            $query->whereBetween('tanggal', [
                $period->tanggal_mulai->toDateString(),
                $period->tanggal_selesai->toDateString(),
            ]);
        }

        $selectedInstructorId = $instructorId ?? $filters['infrastruktur_sik_id'];

        if ($selectedInstructorId !== null) {
            $query->where('infrastruktur_sik_id', $selectedInstructorId);
        }
    }

    /**
     * @param  Collection<int, AbsensiDosen>  $records
     */
    private function buildExportSpreadsheet(
        Collection $records,
        ?PeriodeSik $period,
        ?InfrastrukturSik $instructor
    ): Spreadsheet {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekap Absensi Instruktur');

        $maroon = '7C2525';
        $olive = '6E7040';
        $light = 'F7F3EF';
        $border = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FFB7A9A0'],
                ],
            ],
        ];

        $sheet->mergeCells('A1:G1');
        $sheet->setCellValue('A1', 'REKAP ABSENSI INSTRUKTUR SIKVERSE');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16, 'color' => ['argb' => 'FFFFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF'.$maroon]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);

        $identity = [
            ['Nama Instruktur', $this->instructorDisplayName($instructor)],
            ['KODE', $instructor?->nip ?? 'Semua instruktur'],
            ['Periode Laporan', $period?->nama_periode ?? 'Semua periode'],
            ['Tanggal Pembuatan', now()->format('d-m-Y H:i')],
        ];
        $row = 2;
        foreach ($identity as [$label, $value]) {
            $sheet->setCellValue("A{$row}", $label);
            $sheet->mergeCells("B{$row}:G{$row}");
            $this->setTextCell($sheet, "B{$row}", (string) $value);
            $sheet->getStyle("A{$row}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF'.$maroon]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF'.$light]],
            ]);
            $sheet->getStyle("A{$row}:G{$row}")->applyFromArray($border);
            $row++;
        }

        $headerRow = 7;
        $headers = ['No.', 'Tanggal', 'Jam Masuk', 'Jam Pulang', 'Status', 'Keterangan', 'Dicatat Oleh'];
        foreach ($headers as $index => $header) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValue("{$column}{$headerRow}", $header);
        }
        $sheet->getStyle("A{$headerRow}:G{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF'.$olive]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => $border['borders'],
        ]);
        $sheet->setAutoFilter("A{$headerRow}:G{$headerRow}");
        $sheet->freezePane('A8');

        $dataRow = $headerRow + 1;
        foreach ($records->values() as $index => $attendance) {
            $sheet->setCellValue("A{$dataRow}", $index + 1);
            if ($attendance->tanggal !== null) {
                $sheet->setCellValue("B{$dataRow}", ExcelDate::PHPToExcel($attendance->tanggal->startOfDay()));
                $sheet->getStyle("B{$dataRow}")->getNumberFormat()->setFormatCode('dd-mm-yyyy');
            }
            $this->setTimeCell($sheet, "C{$dataRow}", $attendance->waktu_masuk);
            $this->setTimeCell($sheet, "D{$dataRow}", $attendance->waktu_pulang);
            $this->setTextCell($sheet, "E{$dataRow}", (string) $attendance->status);
            $this->setTextCell($sheet, "F{$dataRow}", (string) ($attendance->keterangan ?? ''));
            $this->setTextCell($sheet, "G{$dataRow}", $attendance->pencatat?->name ?? '-');

            $sheet->getStyle("A{$dataRow}:G{$dataRow}")->applyFromArray([
                'borders' => $border['borders'],
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
            ]);
            $sheet->getStyle("A{$dataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$dataRow}:E{$dataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $dataRow++;
        }

        if ($records->isEmpty()) {
            $sheet->mergeCells("A{$dataRow}:G{$dataRow}");
            $sheet->setCellValue("A{$dataRow}", 'Tidak ada data absensi untuk filter yang dipilih.');
            $sheet->getStyle("A{$dataRow}:G{$dataRow}")->applyFromArray([
                'borders' => $border['borders'],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                'font' => ['italic' => true],
            ]);
            $dataRow++;
        }

        $summaryStart = $dataRow + 1;
        $totalMeetings = $records->count();
        $totalPresent = $records->where('status', 'Hadir')->count();
        $totalAbsent = max(0, $totalMeetings - $totalPresent);
        $percentage = $totalMeetings > 0 ? round(($totalPresent / $totalMeetings) * 100, 1) : 0.0;

        $sheet->mergeCells("A{$summaryStart}:G{$summaryStart}");
        $sheet->setCellValue("A{$summaryStart}", 'RINGKASAN');
        $sheet->getStyle("A{$summaryStart}:G{$summaryStart}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF'.$maroon]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'borders' => $border['borders'],
        ]);

        $summaryRows = [
            ['Jumlah Pertemuan', $totalMeetings],
            ['Jumlah Hadir', $totalPresent],
            ['Jumlah Tidak Hadir', $totalAbsent],
            ['Persentase Kehadiran', $percentage / 100],
        ];
        $summaryRow = $summaryStart + 1;
        foreach ($summaryRows as [$label, $value]) {
            $sheet->setCellValue("A{$summaryRow}", $label);
            $sheet->mergeCells("B{$summaryRow}:G{$summaryRow}");
            $sheet->setCellValue("B{$summaryRow}", $value);
            if ($label === 'Persentase Kehadiran') {
                $sheet->getStyle("B{$summaryRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_00);
            } else {
                $sheet->getStyle("B{$summaryRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER);
            }
            $sheet->getStyle("A{$summaryRow}:G{$summaryRow}")->applyFromArray([
                'borders' => $border['borders'],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF'.$light]],
            ]);
            $sheet->getStyle("A{$summaryRow}")->getFont()->setBold(true)->getColor()->setARGB('FF'.$maroon);
            $sheet->getStyle("B{$summaryRow}:G{$summaryRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $summaryRow++;
        }

        $widths = [6, 14, 12, 12, 14, 42, 24];
        foreach ($widths as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth($width);
        }

        $sheet->getPageSetup()->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageMargins()->setTop(0.5)->setRight(0.4)->setBottom(0.5)->setLeft(0.4);

        return $spreadsheet;
    }

    private function exportFilename(?PeriodeSik $period, ?InfrastrukturSik $instructor): string
    {
        $name = $instructor !== null ? $this->instructorDisplayName($instructor) : 'Semua_Dosen';
        $periodName = $period?->nama_periode ?? 'Semua_Periode';
        $slug = Str::slug($name.'_'.$periodName, '_');

        return 'Rekap_Absensi_Dosen_'.($slug !== '' ? $slug : 'Laporan').'.xlsx';
    }

    private function instructorDisplayName(?InfrastrukturSik $instructor): string
    {
        if ($instructor === null) {
            return 'Semua Instruktur';
        }

        return $instructor->nama ?: ($instructor->user?->name ?? 'Instruktur');
    }

    private function setTextCell(Worksheet $sheet, string $cell, string $value): void
    {
        $sheet->setCellValueExplicit($cell, $this->safeSpreadsheetCell($value), DataType::TYPE_STRING);
    }

    private function setTimeCell(Worksheet $sheet, string $cell, mixed $value): void
    {
        $stringValue = is_string($value) ? trim($value) : '';
        if ($stringValue === '') {
            return;
        }

        $normalized = substr($stringValue, 0, 5);
        if (preg_match('/^\d{2}:\d{2}$/', $normalized) !== 1) {
            $this->setTextCell($sheet, $cell, $stringValue);

            return;
        }

        [$hours, $minutes] = array_map('intval', explode(':', $normalized));
        $sheet->setCellValue($cell, ($hours * 3600 + $minutes * 60) / 86400);
        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('hh:mm');
    }

    private function safeSpreadsheetCell(string $value): string
    {
        return preg_match('/^\s*[=+@\-]/u', $value) === 1 ? "'".$value : $value;
    }
}
