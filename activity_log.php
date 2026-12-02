<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

requireLogin();
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: index.php');
    exit;
}

$pdo = getDB();

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$monthParam = (isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month']))
    ? $_GET['month']
    : date('Y-m');

$startOfMonth = date('Y-m-01 00:00:00', strtotime($monthParam . '-01'));
$endOfMonth = date('Y-m-t 23:59:59', strtotime($monthParam . '-01'));

$rows = [];
$totalRows = 0;
$totalPages = 1;
$availableMonths = [];

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS activity_logs (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, action VARCHAR(100), details TEXT, ip VARCHAR(45), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");

    $mStmt = $pdo->query("SELECT DISTINCT DATE_FORMAT(created_at, '%Y-%m') AS ym FROM activity_logs WHERE created_at IS NOT NULL ORDER BY ym DESC");
    $dbMonths = $mStmt ? $mStmt->fetchAll(PDO::FETCH_COLUMN) : [];
    $monthsList = array_unique(array_merge([date('Y-m')], $dbMonths ?: []));
    for ($i = 0; $i < 6; $i++) {
        $monthsList[] = date('Y-m', strtotime("-$i months"));
    }
    $availableMonths = array_values(array_unique($monthsList));
    rsort($availableMonths);

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM activity_logs a WHERE a.created_at >= :start_date AND a.created_at <= :end_date');
    $countStmt->execute([':start_date' => $startOfMonth, ':end_date' => $endOfMonth]);
    $totalRows = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    $stmt = $pdo->prepare('SELECT a.*, COALESCE(e.full_name, u.full_name) AS full_name, COALESCE(e.staff_id, u.staff_id) AS staff_id 
                           FROM activity_logs a 
                           LEFT JOIN users u ON u.id = a.user_id 
                           LEFT JOIN employees e ON e.user_id = u.id 
                           WHERE a.created_at >= :start_date AND a.created_at <= :end_date 
                           ORDER BY a.id DESC 
                           LIMIT :limit OFFSET :offset');
    $stmt->bindValue(':start_date', $startOfMonth);
    $stmt->bindValue(':end_date', $endOfMonth);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $rows = [];
}

function formatActivityAction($action) {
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

function pageUrl($p, $m) {
    return '?page=' . (int)$p . '&month=' . urlencode($m);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity Log - Administrator</title>
    <link rel="stylesheet" href="css/style.css?v=15">
    <style>
        .container {
            max-width: 1100px;
            margin: 32px auto;
            padding: 0 20px;
        }
        .header-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 12px;
        }
        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            background: #fff;
            color: var(--primary, #33629b);
            border: 1px solid var(--border, #cbd5e1);
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.9rem;
            text-decoration: none;
            transition: all 0.2s ease;
        }
        .back-btn:hover {
            background: var(--surface, #f8fafc);
            border-color: var(--primary, #33629b);
        }
        .panel {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 1px 4px rgba(30, 45, 72, 0.08);
            border: 1px solid var(--border, #cbd5e1);
            overflow: hidden;
        }
        .panel-header {
            padding: 18px 24px;
            border-bottom: 1px solid var(--border, #cbd5e1);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            background: #fff;
        }
        .panel-title {
            margin: 0;
            font-size: 1.3rem;
            color: var(--brand, #2e4468);
        }
        .panel-subtitle {
            color: var(--muted, #64748b);
            font-size: 0.85rem;
            margin-top: 4px;
        }
        .table-responsive {
            overflow-x: auto;
            padding: 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 0.92rem;
        }
        thead th {
            background: var(--surface, #f8fafc);
            color: var(--brand, #2e4468);
            font-weight: 700;
            padding: 14px 20px;
            border-bottom: 1px solid var(--border, #cbd5e1);
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        tbody td {
            padding: 14px 20px;
            border-bottom: 1px solid var(--border, #e2e8f0);
            color: var(--text, #334155);
            vertical-align: top;
        }
        tbody tr:last-child td {
            border-bottom: none;
        }
        tbody tr:hover {
            background: rgba(51, 98, 155, 0.03);
        }
        .action-tag {
            display: inline-block;
            font-weight: 600;
            color: var(--brand, #2e4468);
        }
        .action-details {
            font-size: 0.78rem;
            color: var(--muted, #64748b);
            margin-top: 2px;
            word-break: break-word;
        }
        .time-cell {
            white-space: nowrap;
            color: var(--muted, #64748b);
            font-size: 0.85rem;
        }
        .empty-state {
            padding: 48px 24px;
            text-align: center;
            color: var(--muted, #64748b);
            font-size: 0.95rem;
        }
        .pagination-container {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 12px;
            padding: 16px 24px;
            border-top: 1px solid var(--border, #cbd5e1);
            background: #fff;
        }
        .arrow-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 16px;
            background: var(--primary, #33629b);
            color: #fff;
            border: 1px solid var(--primary, #33629b);
            border-radius: 6px;
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 600;
            transition: all 0.2s ease;
        }
        .arrow-btn:hover {
            background: var(--brand-deep, #233350);
            border-color: var(--brand-deep, #233350);
            color: #fff;
        }
        .arrow-btn.disabled {
            background: #f1f5f9;
            color: #94a3b8;
            border-color: #cbd5e1;
            cursor: not-allowed;
            pointer-events: none;
        }
        .page-info {
            font-size: 0.88rem;
            font-weight: 600;
            color: var(--muted, #64748b);
            padding: 0 8px;
        }
        .month-select {
            padding: 6px 12px;
            font-size: 0.85rem;
            border-radius: 6px;
            border: 1px solid var(--border, #cbd5e1);
            background: #fff;
            cursor: pointer;
            color: var(--text, #334155);
            font-weight: 600;
        }
    </style>
</head>
<body style="background: var(--bg, #f1f5f9);">
    <div class="container">
        <div class="header-bar">
            <div>
                <a href="admin.php" class="back-btn">&larr; Back to Dashboard</a>
            </div>
            <div>
                <form method="GET" style="display: inline-flex; align-items: center; gap: 8px; margin: 0;">
                    <label for="month_select" style="font-size: 0.85rem; font-weight: 600; color: var(--muted);">View Month:</label>
                    <select id="month_select" name="month" onchange="this.form.submit()" class="month-select">
                        <?php foreach ($availableMonths as $ym): ?>
                            <option value="<?= $ym ?>" <?= $ym === $monthParam ? 'selected' : '' ?>>
                                <?= date('F Y', strtotime($ym . '-01')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
        </div>

        <div class="panel">
            <div class="panel-header">
                <div>
                    <h1 class="panel-title">Activity Log</h1>
                    <div class="panel-subtitle">
                        Showing activities for <strong><?= date('F Y', strtotime($startOfMonth)) ?></strong> &bull; <?= $totalRows ?> total recorded &bull; Resets on the 1st of every month
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <?php if (empty($rows)): ?>
                    <div class="empty-state">
                        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin: 0 auto 12px; display: block; color: #94a3b8;"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                        No activities recorded for <?= date('F Y', strtotime($startOfMonth)) ?>.
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Full Name</th>
                                <th>Staff ID</th>
                                <th>Action</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($r['full_name'] ?? '—') ?></strong></td>
                                    <td><?= htmlspecialchars($r['staff_id'] ?? '—') ?></td>
                                    <td><span class="action-tag"><?= htmlspecialchars(formatActivityAction($r['action'])) ?></span></td>
                                    <td class="time-cell"><?= htmlspecialchars($r['created_at']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <?php if ($totalRows > $perPage): ?>
                        <div class="pagination-container">
                            <?php if ($page > 1): ?>
                                <a href="<?= htmlspecialchars(pageUrl($page - 1, $monthParam)) ?>" class="arrow-btn" aria-label="Previous Page">&larr; Prev</a>
                            <?php else: ?>
                                <span class="arrow-btn disabled">&larr; Prev</span>
                            <?php endif; ?>

                            <span class="page-info">
                                Page <?= $page ?> of <?= $totalPages ?> (<?= $totalRows ?> total)
                            </span>

                            <?php if ($page < $totalPages): ?>
                                <a href="<?= htmlspecialchars(pageUrl($page + 1, $monthParam)) ?>" class="arrow-btn" aria-label="Next Page">Next &rarr;</a>
                            <?php else: ?>
                                <span class="arrow-btn disabled">Next &rarr;</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
