<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/pdf_builder.php';

requireLogin();
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: index.php');
    exit;
}

$pdo = getDB();

$format = strtolower(trim((string) ($_GET['format'] ?? 'csv')));
if (!in_array($format, ['csv', 'pdf'], true)) {
    $format = 'csv';
}

$month = (isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month']))
    ? $_GET['month']
    : date('Y-m');

$startOfMonth = date('Y-m-01 00:00:00', strtotime($month . '-01'));
$endOfMonth = date('Y-m-t 23:59:59', strtotime($month . '-01'));

function formatActionTitle($action) {
    $map = [
        'clock_in' => 'Clock In',
        'clock_out' => 'Clock Out',
        'login' => 'Login',
        'logout' => 'Logout',
        'submit_form' => 'Submit Form',
        'upload_profile_picture' => 'Upload Profile Picture',
        'remove_profile_picture' => 'Remove Profile Picture',
        'submit_feedback' => 'Submit Feedback',
        'feedback_reply' => 'Feedback Reply',
    ];
    return $map[$action] ?? ucwords(str_replace(['_', '-'], ' ', (string) $action));
}

try {
    $stmt = $pdo->prepare('SELECT a.*, COALESCE(e.full_name, u.full_name) AS full_name, COALESCE(e.staff_id, u.staff_id) AS staff_id 
                           FROM activity_logs a 
                           LEFT JOIN users u ON u.id = a.user_id 
                           LEFT JOIN employees e ON e.user_id = u.id 
                           WHERE a.created_at >= :start_date AND a.created_at <= :end_date 
                           ORDER BY a.id ASC');
    $stmt->execute([':start_date' => $startOfMonth, ':end_date' => $endOfMonth]);
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $records = [];
}

$filenameBase = 'activity_log_' . $month;

if ($format === 'csv') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filenameBase . '.csv"');
    header('Cache-Control: private, max-age=0, must-revalidate');

    $out = fopen('php://output', 'w');
    // Add UTF-8 BOM so Excel opens with proper character encoding
    fputs($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Time', 'Full Name', 'Staff ID', 'Action', 'Details', 'IP Address']);
    foreach ($records as $r) {
        fputcsv($out, [
            $r['created_at'],
            $r['full_name'] ?? '—',
            $r['staff_id'] ?? '—',
            formatActionTitle($r['action']),
            $r['details'] ?? '',
            $r['ip'] ?? ''
        ]);
    }
    fclose($out);
    exit;
}

if ($format === 'pdf') {
    $monthLabel = date('F Y', strtotime($month . '-01'));
    $generated = date('d M Y, g:i A');
    $pdf = new PdfBuilder(PdfBuilder::A4_HEIGHT, PdfBuilder::A4_WIDTH, 42.0);
    $pdf->startDocument(
        'Activity Log Report',
        'Month: ' . $monthLabel . '   -   Generated ' . $generated,
        'Activity Log Report   -   ' . $monthLabel . '   -   Generated ' . $generated
    );

    $pdf->fieldGrid([
        ['label' => 'Report Period', 'value' => $monthLabel],
        ['label' => 'Total Activities', 'value' => (string) count($records)],
        ['label' => 'Generated At', 'value' => $generated],
    ], 3);

    $pdf->sectionTitle('Activity Log Entries');
    $columns = [
        ['label' => 'Time', 'width' => 1.5],
        ['label' => 'Full Name', 'width' => 2.3],
        ['label' => 'Staff ID', 'width' => 1.2],
        ['label' => 'Action', 'width' => 1.8],
        ['label' => 'Details', 'width' => 3.2],
    ];

    $rows = [];
    foreach ($records as $r) {
        $rows[] = [
            (string) ($r['created_at'] ?? '-'),
            (string) ($r['full_name'] ?? '-'),
            (string) ($r['staff_id'] ?? '-'),
            (string) formatActionTitle($r['action']),
            (string) ($r['details'] ?? '-'),
        ];
    }

    $pdf->table($columns, $rows, [
        'font_size' => 8,
        'header_font_size' => 8,
        'empty_text' => 'No activity log entries found for ' . $monthLabel . '.',
    ]);

    $pdfBody = $pdf->render();

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filenameBase . '.pdf"');
    header('Content-Length: ' . strlen($pdfBody));
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    echo $pdfBody;
    exit;
}
