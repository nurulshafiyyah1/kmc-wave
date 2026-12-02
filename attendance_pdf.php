<?php
declare(strict_types=1);

require_once __DIR__ . '/pdf_builder.php';

function attendanceReportPdf(array $records, array $filters = []): string
{
    $generated = date('d M Y, g:i A');
    $pdf = new PdfBuilder(PdfBuilder::A4_HEIGHT, PdfBuilder::A4_WIDTH, 42.0);
    $pdf->startDocument(
        'Attendance Report',
        'Generated ' . $generated,
        'Attendance Report   -   Generated ' . $generated
    );

    $summary = attendanceSummary($records);
    $pdf->fieldGrid([
        ['label' => 'Total Records', 'value' => (string) $summary['total']],
        ['label' => 'Complete', 'value' => (string) $summary['complete']],
        ['label' => 'Clocked In', 'value' => (string) $summary['clock_in']],
        ['label' => 'Incomplete', 'value' => (string) $summary['incomplete']],
    ], 4);

    $pdf->sectionTitle('Filters Applied');
    $applied = attendanceFilterSummary($filters);
    if ($applied === []) {
        $pdf->emptyLine('None (all records)');
    } else {
        $pdf->fieldGrid(array_map(
            static fn (array $item): array => ['label' => $item[0], 'value' => $item[1]],
            $applied
        ), 4);
    }

    $pdf->sectionTitle('Records');
    $columns = [
        ['label' => 'Date', 'width' => 1.05],
        ['label' => 'Employee', 'width' => 2.5],
        ['label' => 'Staff ID', 'width' => 1.05],
        ['label' => 'Department', 'width' => 1.55],
        ['label' => 'Position', 'width' => 1.55],
        ['label' => 'Clock In', 'width' => 1.0, 'align' => 'center'],
        ['label' => 'Clock Out', 'width' => 1.0, 'align' => 'center'],
        ['label' => 'Status', 'width' => 1.15],
    ];

    $rows = [];
    foreach ($records as $record) {
        $status = (string) ($record['status'] ?? '');
        $rows[] = [
            attendancePdfDate($record['clock_date'] ?? null, 'd M Y'),
            attendancePdfText($record['full_name'] ?? null),
            attendancePdfText($record['staff_id'] ?? null),
            attendancePdfText($record['department'] ?? null),
            attendancePdfText($record['position'] ?? null),
            attendancePdfTime($record['clock_in_time'] ?? null),
            attendancePdfTime($record['clock_out_time'] ?? null),
            ['text' => $status === '' ? '-' : $status] + attendanceStatusStyle($status),
        ];
    }

    $pdf->table($columns, $rows, [
        'font_size' => 8,
        'header_font_size' => 8,
        'empty_text' => 'No attendance records found for these filters.',
    ]);

    return $pdf->render();
}

function attendanceReportPdfFilename(): string
{
    return 'attendance_' . date('Y-m-d') . '.pdf';
}

function attendanceSummary(array $records): array
{
    $summary = ['total' => 0, 'complete' => 0, 'clock_in' => 0, 'incomplete' => 0];
    foreach ($records as $record) {
        $summary['total']++;
        switch ((string) ($record['status'] ?? '')) {
            case 'Complete':
                $summary['complete']++;
                break;
            case 'Clock in':
                $summary['clock_in']++;
                break;
            default:
                $summary['incomplete']++;
        }
    }
    return $summary;
}

function attendanceFilterSummary(array $filters): array
{
    $dateFrom = trim((string) ($filters['date_from'] ?? ''));
    $dateTo = trim((string) ($filters['date_to'] ?? ''));
    $employeeId = trim((string) ($filters['employee_id'] ?? ''));
    $name = trim((string) ($filters['name'] ?? ''));
    $status = trim((string) ($filters['status'] ?? ''));

    $items = [];
    if ($dateFrom !== '' || $dateTo !== '') {
        $items[] = ['Date Range', ($dateFrom !== '' ? $dateFrom : 'Any') . '  to  ' . ($dateTo !== '' ? $dateTo : 'Any')];
    }
    if ($employeeId !== '') {
        $items[] = ['Employee ID', $employeeId];
    }
    if ($name !== '') {
        $items[] = ['Name Contains', $name];
    }
    if ($status !== '') {
        $items[] = ['Status', $status];
    }
    return $items;
}

function attendanceStatusStyle(string $status): array
{
    return match ($status) {
        'Complete' => ['bg' => PdfBuilder::COLOR_OK_BG, 'fg' => PdfBuilder::COLOR_OK],
        'Clock in' => ['bg' => PdfBuilder::COLOR_INFO_BG, 'fg' => PdfBuilder::COLOR_PRIMARY],
        default => ['bg' => PdfBuilder::COLOR_DANGER_BG, 'fg' => PdfBuilder::COLOR_DANGER],
    };
}

function attendancePdfText($value): string
{
    return ($value === null || trim((string) $value) === '') ? '-' : (string) $value;
}

function attendancePdfDate($value, string $format): string
{
    if (!$value) {
        return '-';
    }
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? (string) $value : date($format, $timestamp);
}

function attendancePdfTime($value): string
{
    return attendancePdfDate($value, 'h:i A');
}