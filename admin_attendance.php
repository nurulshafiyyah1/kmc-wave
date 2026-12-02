<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/attendance_pdf.php';
requireLogin();
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: index.php');
    exit;
}
$pdo = getDB();
if (isset($_GET['download']) && $_GET['download'] === 'pdf') {
    $dateFrom = $_GET['date_from'] ?? '';
    $dateTo = $_GET['date_to'] ?? '';
    $employeeId = $_GET['employee_id'] ?? '';
    $nameSearch = $_GET['name'] ?? '';
    $statusFilter = $_GET['status'] ?? '';
    $where = [];
    $params = [];
    if ($dateFrom) {
        $where[] = 'a.clock_date >= ?';
        $params[] = $dateFrom;
    }
    if ($dateTo) {
        $where[] = 'a.clock_date <= ?';
        $params[] = $dateTo;
    }
    if ($employeeId) {
        $where[] = 'u.id = (SELECT user_id FROM employees WHERE id = ?)';
        $params[] = (int) $employeeId;
    }
    if ($nameSearch) {
        $where[] = 'COALESCE(e.full_name, u.full_name) LIKE ?';
        $params[] = '%' . $nameSearch . '%';
    }
    if ($statusFilter) {
        $where[] = 'a.status = ?';
        $params[] = $statusFilter;
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare(
        "SELECT a.*, COALESCE(e.full_name, u.full_name) AS full_name, COALESCE(e.staff_id, u.staff_id) AS staff_id, e.department AS department, e.position AS position
         FROM attendance a
         LEFT JOIN users u ON u.id = a.user_id
         LEFT JOIN employees e ON e.user_id = u.id
         $whereSql
         ORDER BY a.clock_date DESC, COALESCE(e.full_name, u.full_name)"
    );
    $stmt->execute($params);
    $records = $stmt->fetchAll();
    $pdfBody = attendanceReportPdf($records, [
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'employee_id' => $employeeId,
        'name' => $nameSearch,
        'status' => $statusFilter,
    ]);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . attendanceReportPdfFilename() . '"');
    header('Content-Length: ' . strlen($pdfBody));
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    echo $pdfBody;
    exit;
}
if (isset($_GET['download']) && $_GET['download'] === 'csv') {
    $dateFrom = $_GET['date_from'] ?? '';
    $dateTo = $_GET['date_to'] ?? '';
    $employeeId = $_GET['employee_id'] ?? '';
    $nameSearch = $_GET['name'] ?? '';
    $where = [];
    $params = [];
    if ($dateFrom) {
        $where[] = 'a.clock_date >= ?';
        $params[] = $dateFrom;
    }
    if ($dateTo) {
        $where[] = 'a.clock_date <= ?';
        $params[] = $dateTo;
    }
    if ($employeeId) {
        $where[] = 'u.id = (SELECT user_id FROM employees WHERE id = ?)';
        $params[] = (int) $employeeId;
    }
    if ($nameSearch) {
        $where[] = 'COALESCE(e.full_name, u.full_name) LIKE ?';
        $params[] = '%' . $nameSearch . '%';
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare(
        "SELECT a.*, COALESCE(e.full_name, u.full_name) AS full_name, COALESCE(e.staff_id, u.staff_id) AS staff_id, e.department AS department, e.position AS position
         FROM attendance a
         LEFT JOIN users u ON u.id = a.user_id
         LEFT JOIN employees e ON e.user_id = u.id
         $whereSql
         ORDER BY a.clock_date DESC, COALESCE(e.full_name, u.full_name)"
    );
    $stmt->execute($params);
    $records = $stmt->fetchAll();
    $filename = 'attendance_' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Employee', 'Staff ID', 'Department', 'Position', 'Clock In', 'Clock Out', 'Status']);
    foreach ($records as $r) {
        fputcsv($out, [
            $r['clock_date'],
            $r['full_name'] ?? '—',
            $r['staff_id'] ?? '—',
            $r['department'] ?? '—',
            $r['position'] ?? '—',
            $r['clock_in_time'] ?? '',
            $r['clock_out_time'] ?? '',
            $r['status'] ?? ''
        ]);
    }
    fclose($out);
    exit;
}
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';
$employeeId = $_GET['employee_id'] ?? '';
$nameSearch = $_GET['name'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;
$where = [];
$params = [];
if ($dateFrom) {
    $where[] = 'a.clock_date >= ?';
    $params[] = $dateFrom;
}
if ($dateTo) {
    $where[] = 'a.clock_date <= ?';
    $params[] = $dateTo;
}
if ($employeeId) {
    $where[] = 'u.id = (SELECT user_id FROM employees WHERE id = ?)';
    $params[] = (int) $employeeId;
}
if ($nameSearch) {
    $where[] = 'COALESCE(e.full_name, u.full_name) LIKE ?';
    $params[] = '%' . $nameSearch . '%';
}
if ($statusFilter) {
    $where[] = 'a.status = ?';
    $params[] = $statusFilter;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$countParams = $params;
$totalStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM attendance a
     LEFT JOIN users u ON u.id = a.user_id
     LEFT JOIN employees e ON e.user_id = u.id
     $whereSql"
);
$totalStmt->execute($countParams);
$total = (int) $totalStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$stmt = $pdo->prepare(
    "SELECT a.*, COALESCE(e.full_name, u.full_name) AS full_name, COALESCE(e.staff_id, u.staff_id) AS staff_id, e.department AS department, e.position AS position
     FROM attendance a
     LEFT JOIN users u ON u.id = a.user_id
     LEFT JOIN employees e ON e.user_id = u.id
     $whereSql
     ORDER BY a.clock_date DESC, COALESCE(e.full_name, u.full_name)
     LIMIT ? OFFSET ?"
);
$paramIndex = 1;
foreach ($params as $val) {
    $stmt->bindValue($paramIndex++, $val);
}
$stmt->bindValue($paramIndex++, (int) $perPage, PDO::PARAM_INT);
$stmt->bindValue($paramIndex++, (int) $offset, PDO::PARAM_INT);
$stmt->execute();
$records = $stmt->fetchAll();
$employees = $pdo->query('SELECT id, full_name, staff_id FROM employees ORDER BY full_name')->fetchAll();
function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
function fmtDate($value)
{
    if (!$value) return '—';
    $ts = strtotime($value);
    return $ts === false ? h($value) : date('D, M d, Y', $ts);
}
function fmtTime($value)
{
    if (!$value) return '—';
    $ts = strtotime($value);
    return $ts === false ? h($value) : date('h:i A', $ts);
}
function renderStatus($status)
{
    $class = $status === 'Complete' ? 'in' : ($status === 'Clock in' ? 'in' : 'out');
    return '<span class="status ' . $class . '">' . h($status) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Management - Admin</title>
    <link rel="stylesheet" href="css/style.css?v=15">
    <style>
        body { background: var(--surface); color: var(--text); font-family: Arial, sans-serif;
               display: flex; flex-direction: column; min-height: 100vh; margin: 0; }
        main.wrap { flex: 1 0 auto; }
        .main-header { width: 100%; }
        .wrap { width: 100%; max-width: none; margin: 30px 0; padding: 0 20px; }
        .header { display: flex; justify-content: space-between; align-items: center; gap: 20px; margin-bottom: 22px; flex-wrap: wrap; }
        .header h1 { margin: 0 0 6px; }
        .header p { margin: 0; color: var(--muted); }
        .btn { display: inline-block; padding: 10px 16px; border-radius: 9px; text-decoration: none; font-weight: 700; cursor: pointer; border: none; }
        .btn-primary { color: #fff; background: var(--primary); }
        .btn-primary:hover { background: var(--primary); }
        .btn-secondary { color: var(--text); background: var(--border); }
        .btn-secondary:hover { background: var(--border); }
        .section { background: #fff; border: 1px solid var(--border); border-radius: 8px; padding: 24px; margin-bottom: 20px; box-shadow: 0 1px 5px rgba(30, 45, 72, 0.06); }
        .section h2 { margin: 0 0 18px; padding-bottom: 10px; border-bottom: 2px solid var(--border); font-size: 1.2rem; }
        .filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; align-items: end; }
        .filter-group label { display: block; margin-bottom: 6px; font-size: 0.75rem; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: 0.04em; }
        .filter-group input, .filter-group select { width: 100%; padding: 10px 12px; border: 1px solid var(--border); border-radius: 8px; font-size: 0.9rem; background: #fff; }
        .filter-row { display: flex; gap: 12px; flex-wrap: wrap; align-items: end; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
        th, td { padding: 10px 12px; border-bottom: 1px solid var(--border); text-align: left; vertical-align: top; }
        th { background: var(--surface); font-weight: 700; color: var(--text); white-space: nowrap; }
        tr:hover td { background: var(--surface); }
        .status.in { background: var(--ok-bg); color: var(--ok-hover); }
        .status.out { background: var(--danger-bg); color: var(--danger); }
        .status { display: inline-block; padding: 4px 10px; border-radius: 3px; font-size: 0.72rem; font-weight: 700; }
        .pagination { display: flex; justify-content: center; gap: 6px; margin-top: 20px; flex-wrap: wrap; }
        .page-btn { padding: 8px 14px; border: 1px solid var(--border); border-radius: 8px; text-decoration: none; color: var(--text); background: #fff; font-weight: 600; }
        .page-btn.active { background: var(--primary); color: #fff; border-color: var(--primary); }
        .page-btn:hover:not(.active) { background: var(--surface); }
        .empty { padding: 40px; text-align: center; color: var(--muted); font-style: italic; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 16px; margin-bottom: 24px; }
        .stat-card { background: #fff; border: 1px solid var(--border); border-radius: 8px; padding: 18px; text-align: center; }
        .stat-value { font-size: 2rem; font-weight: 700; color: var(--brand); }
        .stat-label { font-size: 0.75rem; color: var(--muted); text-transform: uppercase; letter-spacing: 0.04em; margin-top: 4px; }
        .stat-card.today { border-top: 3px solid var(--primary); }
        .stat-card.complete { border-top: 3px solid var(--ok); }
        .stat-card.incomplete { border-top: 3px solid var(--accent); }
        .stat-card.total { border-top: 3px solid var(--brand); }
        @media (max-width: 768px) {
            th, td { padding: 8px; font-size: 0.8rem; }
            .filters { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>
<main class="wrap">
    <section class="section">
        <h2>Statistics</h2>
        <?php
        $today = date('Y-m-d');
        $todayCount = (int) $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE clock_date = ?")->execute([$today]) ? $pdo->query("SELECT COUNT(*) FROM attendance WHERE clock_date = '$today'")->fetchColumn() : 0;
        $completeCount = (int) $pdo->query("SELECT COUNT(*) FROM attendance WHERE status = 'Complete'")->fetchColumn();
        $incompleteCount = (int) $pdo->query("SELECT COUNT(*) FROM attendance WHERE status IN ('Clock in', 'Not Complete')")->fetchColumn();
        $totalCount = (int) $pdo->query("SELECT COUNT(*) FROM attendance")->fetchColumn();
        ?>
        <div class="stats-grid">
            <div class="stat-card today">
                <div class="stat-value"><?= $todayCount ?></div>
                <div class="stat-label">Today's Records</div>
            </div>
            <div class="stat-card complete">
                <div class="stat-value"><?= $completeCount ?></div>
                <div class="stat-label">Complete</div>
            </div>
            <div class="stat-card incomplete">
                <div class="stat-value"><?= $incompleteCount ?></div>
                <div class="stat-label">Incomplete</div>
            </div>
            <div class="stat-card total">
                <div class="stat-value"><?= $totalCount ?></div>
                <div class="stat-label">Total Records</div>
            </div>
        </div>
    </section>
    <section class="section">
        <h2>Filters & Export</h2>
        <form method="GET" class="filter-row">
            <div class="filter-group" style="flex: 1; min-width: 160px;">
                <label>Date From</label>
                <input type="date" name="date_from" value="<?= h($dateFrom) ?>">
            </div>
            <div class="filter-group" style="flex: 1; min-width: 160px;">
                <label>Date To</label>
                <input type="date" name="date_to" value="<?= h($dateTo) ?>">
            </div>
            <div class="filter-group" style="flex: 1; min-width: 200px;">
                <label>Employee</label>
                <select name="employee_id">
                    <option value="">All Employees</option>
                    <?php foreach ($employees as $emp): ?>
                        <option value="<?= $emp['id'] ?>" <?= $employeeId == $emp['id'] ? 'selected' : '' ?>>
                            <?= h($emp['full_name']) ?> (<?= h($emp['staff_id']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group" style="flex: 1; min-width: 200px;">
                <label>Search by Name</label>
                <input type="text" name="name" value="<?= h($nameSearch) ?>" placeholder="e.g. Ali Ahmad">
            </div>
            <div class="filter-group" style="flex: 1; min-width: 150px;">
                <label>Status</label>
                <select name="status">
                    <option value="">All Status</option>
                    <option value="Complete" <?= $statusFilter === 'Complete' ? 'selected' : '' ?>>Complete</option>
                    <option value="Clock in" <?= $statusFilter === 'Clock in' ? 'selected' : '' ?>>Clock In</option>
                    <option value="Not Complete" <?= $statusFilter === 'Not Complete' ? 'selected' : '' ?>>Not Complete</option>
                </select>
            </div>
            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-primary" style="padding: 10px 20px;">Filter</button>
            </div>
        </form>
        <div style="display: flex; gap: 8px; margin-top: 12px; flex-wrap: wrap;">
            <a href="?download=pdf<?= $dateFrom ? '&date_from=' . urlencode($dateFrom) : '' ?><?= $dateTo ? '&date_to=' . urlencode($dateTo) : '' ?><?= $employeeId ? '&employee_id=' . urlencode($employeeId) : '' ?><?= $nameSearch ? '&name=' . urlencode($nameSearch) : '' ?><?= $statusFilter ? '&status=' . urlencode($statusFilter) : '' ?>" class="btn btn-primary" style="padding: 10px 20px;">Download PDF</a>
            <a href="?download=csv<?= $dateFrom ? '&date_from=' . urlencode($dateFrom) : '' ?><?= $dateTo ? '&date_to=' . urlencode($dateTo) : '' ?><?= $employeeId ? '&employee_id=' . urlencode($employeeId) : '' ?><?= $nameSearch ? '&name=' . urlencode($nameSearch) : '' ?><?= $statusFilter ? '&status=' . urlencode($statusFilter) : '' ?>" class="btn btn-secondary" style="padding: 10px 20px;">Download CSV</a>
        </div>
    </section>
<section class="section">
        <h2>Attendance Records (<?= $total ?>)</h2>
        <?php if (!$records): ?>
            <div class="empty">No attendance records found.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Employee</th>
                            <th>Staff ID</th>
                            <th>Department</th>
                            <th>Position</th>
                            <th>Clock In</th>
                            <th>Clock Out</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($records as $r): ?>
                            <tr>
                                <td style="white-space: nowrap;"><?= fmtDate($r['clock_date']) ?></td>
                                <td><?= h($r['full_name'] ?? '—') ?></td>
                                <td><?= h($r['staff_id'] ?? '—') ?></td>
                                <td><?= h($r['department'] ?? '—') ?></td>
                                <td><?= h($r['position'] ?? '—') ?></td>
                                <td><?= fmtTime($r['clock_in_time']) ?></td>
                                <td><?= fmtTime($r['clock_out_time']) ?></td>
                                <td><?= renderStatus($r['status'] ?? '') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a class="page-btn" href="?page=<?= $page - 1 ?><?= $dateFrom ? '&date_from=' . urlencode($dateFrom) : '' ?><?= $dateTo ? '&date_to=' . urlencode($dateTo) : '' ?><?= $employeeId ? '&employee_id=' . urlencode($employeeId) : '' ?><?= $nameSearch ? '&name=' . urlencode($nameSearch) : '' ?><?= $statusFilter ? '&status=' . urlencode($statusFilter) : '' ?>">&laquo; Prev</a>
                    <?php endif; ?>
                    <?php
                    $start = max(1, $page - 2);
                    $end = min($totalPages, $page + 2);
                    for ($i = $start; $i <= $end; $i++): ?>
                        <a class="page-btn<?= $i === $page ? ' active' : '' ?>" href="?page=<?= $i ?><?= $dateFrom ? '&date_from=' . urlencode($dateFrom) : '' ?><?= $dateTo ? '&date_to=' . urlencode($dateTo) : '' ?><?= $employeeId ? '&employee_id=' . urlencode($employeeId) : '' ?><?= $nameSearch ? '&name=' . urlencode($nameSearch) : '' ?><?= $statusFilter ? '&status=' . urlencode($statusFilter) : '' ?>"><?= $i ?></a>
                    <?php endfor; ?>
                    <?php if ($page < $totalPages): ?>
                        <a class="page-btn" href="?page=<?= $page + 1 ?><?= $dateFrom ? '&date_from=' . urlencode($dateFrom) : '' ?><?= $dateTo ? '&date_to=' . urlencode($dateTo) : '' ?><?= $employeeId ? '&employee_id=' . urlencode($employeeId) : '' ?><?= $nameSearch ? '&name=' . urlencode($nameSearch) : '' ?><?= $statusFilter ? '&status=' . urlencode($statusFilter) : '' ?>">Next &raquo;</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</main>
</body>
</html>