<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
requireLogin();
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: index.php');
    exit;
}
$pdo = getDB();

define('ONLINE_WINDOW_MINUTES', 5);
$onlineCutoff = date('Y-m-d H:i:s', time() - (ONLINE_WINDOW_MINUTES * 60));

$notice = '';
$noticeType = 'success';
if (isset($_GET['msg']) && $_GET['msg'] !== '') {
    $notice = (string) $_GET['msg'];
    $noticeType = ($_GET['type'] ?? '') === 'error' ? 'error' : 'success';
}

if (isset($_GET['download']) && $_GET['download'] === 'csv') {
    $search = $_GET['search'] ?? '';
    $department = $_GET['department'] ?? '';
    $status = $_GET['status'] ?? '';
    $where = [];
    $params = [];
    if ($search !== '') {
        $where[] = '(e.full_name LIKE ? OR e.staff_id LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
        $searchTerm = '%' . $search . '%';
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }
    if ($department) {
        $where[] = 'e.department = ?';
        $params[] = $department;
    }
    if ($status) {
        $where[] = 'u.status = ?';
        $params[] = $status;
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare(
        "SELECT u.id AS user_id, u.username, u.email AS user_email, u.status AS user_status,
                u.role, u.last_login, u.created_at AS user_created_at, u.quick_access,
                e.id AS employee_id, e.staff_id, e.full_name, e.ic_number, e.dob, e.gender,
                e.phone, e.citizenship, e.nationality, e.address, e.negeri, e.daerah,
                e.postcode, e.department, e.position, e.start_date, e.employment_type,
                e.work_location,
                (SELECT MAX(s.last_seen) FROM user_sessions s WHERE s.user_id = u.id) AS last_seen
         FROM users u
         LEFT JOIN employees e ON e.user_id = u.id
         $whereSql
         ORDER BY (u.status = 'active') DESC, e.full_name"
    );
    $stmt->execute($params);
    $employees = $stmt->fetchAll();
    $filename = 'users_' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Username', 'Full Name', 'Staff ID', 'IC Number', 'Date of Birth', 'Gender', 'Phone', 'Email',
        'Citizenship', 'Nationality', 'Address', 'Negeri', 'Daerah', 'Postcode',
        'Department', 'Position', 'Start Date', 'Employment Type', 'Work Location',
        'Account Status', 'Quick Access', 'Role', 'Online', 'Last Seen', 'Last Login', 'Registered At'
    ]);
    foreach ($employees as $e) {
        $quickAccessLabel = '';
        if (!empty($e['quick_access'])) {
            $quickAccessLabel = $e['quick_access'] === 'attendance' ? 'Attendance' : 'EMS';
        }
        fputcsv($out, [
            $e['username'],
            $e['full_name'],
            $e['staff_id'] ?? '',
            $e['ic_number'] ?? '',
            $e['dob'] ?? '',
            $e['gender'] ?? '',
            $e['phone'] ?? '',
            $e['user_email'] ?? '',
            $e['citizenship'] ?? '',
            $e['nationality'] ?? '',
            $e['address'] ?? '',
            $e['negeri'] ?? '',
            $e['daerah'] ?? '',
            $e['postcode'] ?? '',
            $e['department'] ?? '',
            $e['position'] ?? '',
            $e['start_date'] ?? '',
            $e['employment_type'] ?? '',
            $e['work_location'] ?? '',
            $e['user_status'] ?? '',
            $quickAccessLabel,
            $e['role'] ?? '',
            $e['last_seen'] ? 'Yes' : 'No',
            $e['last_seen'] ?? '',
            $e['last_login'] ?? '',
            $e['user_created_at'] ?? ''
        ]);
    }
    fclose($out);
    exit;
}
$departmentFilter = $_GET['department'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$activityFilter = $_GET['activity'] ?? '';
$searchFilter = $_GET['search'] ?? '';
$departments = $pdo->query('SELECT DISTINCT department FROM employees WHERE department IS NOT NULL AND department != "" ORDER BY department')->fetchAll(PDO::FETCH_COLUMN);

$where = [];
$params = [];
if ($departmentFilter !== '') {
    $where[] = 'e.department = ?';
    $params[] = $departmentFilter;
}
if (in_array($statusFilter, ['active', 'inactive'], true)) {
    $where[] = 'u.status = ?';
    $params[] = $statusFilter;
}
if ($searchFilter !== '') {
    $where[] = '(e.full_name LIKE ? OR e.staff_id LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
    $searchTerm = '%' . $searchFilter . '%';
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "SELECT u.id AS user_id, u.username, u.email AS user_email, u.status AS user_status,
               u.role, u.last_login, u.created_at AS user_created_at, u.quick_access,
               e.id AS employee_id, e.staff_id, e.full_name, e.ic_number, e.phone,
               e.department, e.position, e.start_date, e.employment_type,
               (SELECT MAX(s.last_seen) FROM user_sessions s WHERE s.user_id = u.id) AS last_seen
        FROM users u
        LEFT JOIN employees e ON e.user_id = u.id
        $whereSql
        ORDER BY (u.status = 'active') DESC, e.full_name";

if ($activityFilter === 'online') {
    $sql = "SELECT u.id AS user_id, u.username, u.email AS user_email, u.status AS user_status,
                   u.role, u.last_login, u.created_at AS user_created_at, u.quick_access,
                   e.id AS employee_id, e.staff_id, e.full_name, e.ic_number, e.phone,
                   e.department, e.position, e.start_date, e.employment_type,
                   MAX(s.last_seen) AS last_seen
            FROM users u
            LEFT JOIN employees e ON e.user_id = u.id
            INNER JOIN user_sessions s ON s.user_id = u.id AND s.last_seen >= '$onlineCutoff'
            $whereSql
            GROUP BY u.id
            ORDER BY e.full_name";
} elseif ($activityFilter === 'offline') {
    $sql = "SELECT u.id AS user_id, u.username, u.email AS user_email, u.status AS user_status,
                   u.role, u.last_login, u.created_at AS user_created_at, u.quick_access,
                   e.id AS employee_id, e.staff_id, e.full_name, e.ic_number, e.phone,
                   e.department, e.position, e.start_date, e.employment_type,
                   (SELECT MAX(s.last_seen) FROM user_sessions s WHERE s.user_id = u.id) AS last_seen
            FROM users u
            LEFT JOIN employees e ON e.user_id = u.id
            $whereSql " . ($whereSql ? 'AND' : 'WHERE') . "
                   (u.last_login IS NULL OR u.last_login < '$onlineCutoff')
            ORDER BY (u.status = 'active') DESC, e.full_name";
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$employees = $stmt->fetchAll();

try {
    $pdo->prepare('DELETE FROM user_sessions WHERE last_seen < ?')
        ->execute([date('Y-m-d H:i:s', time() - (86400 * 7))]);
} catch (Throwable $e) {
    error_log('[admin] session cleanup failed: ' . $e->getMessage());
}

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
function fmtDate($value)
{
    if (!$value) return '—';
    $ts = strtotime($value);
    return $ts === false ? h($value) : date('M d, Y', $ts);
}
function fmtDateTime($value)
{
    if (!$value) return '—';
    $ts = strtotime($value);
    return $ts === false ? h($value) : date('M d, Y g:i A', $ts);
}
function renderStatus($status)
{
    if ($status === '') {
        return '<span class="status none">no account</span>';
    }
    $class = $status === 'active' ? 'in' : 'out';
    $label = $status === 'active' ? 'Active' : 'Inactive';
    return '<span class="status ' . $class . '">' . $label . '</span>';
}
function renderRole($role)
{
    if ($role === '' || $role === null) {
        return '<span class="role-badge staff">—</span>';
    }
    $class = $role === 'admin' ? 'admin' : 'staff';
    return '<span class="role-badge ' . $class . '">' . h($role) . '</span>';
}
function renderQuickAccess($quickAccess)
{
    if ($quickAccess === '' || $quickAccess === null) {
        return '<span class="pill idle">None</span>';
    }
    $label = $quickAccess === 'attendance' ? 'Attendance' : 'EMS';
    $class = $quickAccess === 'attendance' ? 'online' : 'offline';
    return '<span class="pill ' . $class . '">' . h($label) . '</span>';
}
function isOnline($lastSeen, $cutoff)
{
    return $lastSeen !== null && $lastSeen !== '' && strtotime($lastSeen) >= strtotime($cutoff);
}
function renderActivity($lastSeen, $cutoff)
{
    if (isOnline($lastSeen, $cutoff)) {
        return '<span class="pill online">Online now</span>';
    }
    if (!$lastSeen) {
        return '<span class="pill idle">No session yet</span>';
    }
    $mins = (int) floor((time() - strtotime($lastSeen)) / 60);
    if ($mins < 60) {
        $text = $mins <= 1 ? '1 min ago' : $mins . ' mins ago';
    } elseif ($mins < 1440) {
        $text = floor($mins / 60) . 'h ago';
    } else {
        $text = floor($mins / 1440) . 'd ago';
    }
    return '<span class="pill offline">Last seen ' . h($text) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Accounts - Admin</title>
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
        .filters { display: flex; gap: 16px; flex-wrap: wrap; align-items: end; }
        .filter-group { flex: 1; min-width: 180px; }
        .filter-group label { display: block; margin-bottom: 6px; font-size: 0.75rem; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: 0.04em; }
        .filter-group select { width: 100%; padding: 10px 12px; border: 1px solid var(--border); border-radius: 8px; font-size: 0.9rem; background: #fff; }
        .filter-row { display: flex; gap: 12px; flex-wrap: wrap; align-items: end; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 0.8rem; }
        th, td { padding: 10px 12px; border-bottom: 1px solid var(--border); text-align: left; vertical-align: top; }
        th { background: var(--surface); font-weight: 700; color: var(--text); white-space: nowrap; }
        tr:hover td { background: var(--surface); }
        .status.in { background: var(--ok-bg); color: var(--ok-hover); }
        .status.out { background: var(--danger-bg); color: var(--danger); }
        .status.none { background: var(--surface); color: var(--muted); }
        .status { display: inline-block; padding: 4px 10px; border-radius: 3px; font-size: 0.72rem; font-weight: 700; }
        .pill { display: inline-block; padding: 4px 10px; border-radius: 3px; font-size: 0.72rem; font-weight: 700; white-space: nowrap; }
        .pill.online { background: var(--ok-bg); color: var(--ok-hover); border: 1px solid var(--ok-border); }
        .pill.offline { background: var(--surface); color: var(--muted); border: 1px solid var(--border); }
        .pill.idle { background: var(--surface); color: var(--muted); border: 1px dashed var(--border); }
        .notice { padding: 13px 16px; border-radius: 6px; margin-bottom: 20px; font-size: 0.9rem; font-weight: 600; }
        .notice.success { background: var(--ok-bg); color: var(--ok-hover); border: 1px solid var(--ok-border); }
        .notice.error { background: var(--danger-bg); color: var(--danger); border: 1px solid var(--danger-border); }
        .btn-status { padding: 6px 12px; font-size: 0.75rem; font-weight: 700; border-radius: 4px; cursor: pointer; border: 1px solid transparent; }
        .btn-deactivate { background: var(--danger-bg); color: var(--danger); border-color: var(--danger-border); }
        .btn-deactivate:hover { background: var(--danger); color: #fff; }
        .btn-activate { background: var(--ok-bg); color: var(--ok-hover); border-color: var(--ok-border); }
        .btn-activate:hover { background: var(--ok); color: #fff; }
        .btn-status:disabled { opacity: 0.45; cursor: not-allowed; }
        .who { font-weight: 700; color: var(--brand); }
        .sub { color: var(--muted); font-size: 0.75rem; }
        .actions-cell { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
        .form-inline { display: inline; }
        .role-badge { display: inline-block; padding: 4px 10px; border-radius: 3px; font-size: 0.72rem; font-weight: 700; text-transform: capitalize; }
        .role-badge.admin { background: var(--info-bg); color: var(--primary); }
        .role-badge.staff { background: var(--surface); color: var(--muted); }
        .empty { padding: 40px; text-align: center; color: var(--muted); font-style: italic; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 16px; margin-bottom: 24px; }
        .stat-card { background: #fff; border: 1px solid var(--border); border-radius: 8px; padding: 18px; text-align: center; }
        .stat-value { font-size: 2rem; font-weight: 700; color: var(--brand); }
        .stat-label { font-size: 0.75rem; color: var(--muted); text-transform: uppercase; letter-spacing: 0.04em; margin-top: 4px; }
        .stat-card.total { border-top: 3px solid var(--brand); }
        .stat-card.active { border-top: 3px solid var(--ok); }
        .stat-card.inactive { border-top: 3px solid var(--danger); }
        .stat-card.online { border-top: 3px solid var(--accent); }
        @media (max-width: 768px) {
            th, td { padding: 8px; font-size: 0.75rem; }
            .filters { flex-direction: column; align-items: stretch; }
            .filter-group { min-width: 0; }
        }
    </style>
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>
<main class="wrap">
    <?php if ($notice !== ''): ?>
        <div class="notice <?= $noticeType ?>"><?= h($notice) ?></div>
    <?php endif; ?>
    <section class="section">
        <h2>Statistics</h2>
        <?php
        $totalAccounts = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $activeEmp = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
        $inactiveEmp = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'inactive'")->fetchColumn();
        $onlineStmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT s.user_id) FROM user_sessions s
             JOIN users u ON u.id = s.user_id
             WHERE s.last_seen >= ? AND u.status = 'active'"
        );
        $onlineStmt->execute([$onlineCutoff]);
        $onlineNow = (int) $onlineStmt->fetchColumn();
        ?>
        <div class="stats-grid">
            <div class="stat-card total">
                <div class="stat-value"><?= $totalAccounts ?></div>
                <div class="stat-label">Total Accounts</div>
            </div>
            <div class="stat-card active">
                <div class="stat-value"><?= $activeEmp ?></div>
                <div class="stat-label">Active</div>
            </div>
            <div class="stat-card inactive">
                <div class="stat-value"><?= $inactiveEmp ?></div>
                <div class="stat-label">Inactive</div>
            </div>
            <div class="stat-card online">
                <div class="stat-value"><?= $onlineNow ?></div>
                <div class="stat-label">Online Now</div>
            </div>
        </div>
    </section>
    <section class="section">
        <h2>Filters &amp; Export</h2>
        <form method="GET" class="filter-row">
            <div class="filter-group" style="min-width: 250px;">
                <label>Quick Search</label>
                <input type="text" name="search" value="<?= h($searchFilter) ?>" placeholder="Name, staff ID, username, email..." class="form-input" style="width: 100%; padding: 10px 12px; border: 1px solid var(--border); border-radius: 8px; font-size: 0.9rem;">
            </div>
            <div class="filter-group">
                <label>Department</label>
                <select name="department">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $dept): ?>
                        <option value="<?= h($dept) ?>" <?= $departmentFilter === $dept ? 'selected' : '' ?>><?= h($dept) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label>Account Status</label>
                <select name="status">
                    <option value="">All Status</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="filter-group">
                <label>Activity</label>
                <select name="activity">
                    <option value="">Everyone</option>
                    <option value="online" <?= $activityFilter === 'online' ? 'selected' : '' ?>>Online now</option>
                    <option value="offline" <?= $activityFilter === 'offline' ? 'selected' : '' ?>>Offline</option>
                </select>
            </div>
            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-primary" style="padding: 10px 20px;">Filter</button>
                <a href="?download=csv<?= $searchFilter ? '&search=' . urlencode($searchFilter) : '' ?><?= $departmentFilter ? '&department=' . urlencode($departmentFilter) : '' ?><?= $statusFilter ? '&status=' . urlencode($statusFilter) : '' ?>" class="btn btn-secondary" style="padding: 10px 20px;">Download CSV</a>
                <?php if ($searchFilter !== '' || $departmentFilter !== '' || $statusFilter !== '' || $activityFilter !== ''): ?>
                    <a href="admin_employees.php" class="btn btn-secondary" style="padding: 10px 20px;">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </section>
    <section class="section">
        <h2>Accounts (<?= count($employees) ?>)</h2>
        <?php if (empty($employees)): ?>
            <div class="empty">No accounts match this filter.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Staff ID</th>
                            <th>Contact</th>
                            <th>Department</th>
                            <th>Position</th>
                            <th>Start Date</th>
                            <th>Account Status</th>
                            <th>Quick Access</th>
                            <th>Activity</th>
                            <th>Last Login</th>
                            <th>Role</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($employees as $emp): ?>
                            <?php
                            $empId = (int) ($emp['employee_id'] ?? 0);
                            $isSelf = (int) $emp['user_id'] === (int) ($_SESSION['user_id'] ?? 0);
                            $currentStatus = (string) ($emp['user_status'] ?? '');
                            $nextStatus = $currentStatus === 'active' ? 'inactive' : 'active';
                            $activeFilters = array_filter([
                                'department' => $departmentFilter,
                                'status' => $statusFilter,
                                'activity' => $activityFilter,
                            ]);
                            $returnTo = '/admin_employees.php' . ($activeFilters ? '?' . http_build_query($activeFilters) : '');
                            ?>
                            <tr>
                                <td>
                                    <div class="who"><?= h($emp['full_name'] ?: strtolower($emp['username'])) ?></div>
                                    <div class="sub text-lowercase">@<?= h(strtolower($emp['username'])) ?><?= $isSelf ? ' (you)' : '' ?></div>
                                </td>
                                <td><?= $emp['staff_id'] ? h($emp['staff_id']) : '<span class="sub">—</span>' ?></td>
                                <td>
                                    <div class="text-lowercase"><?= h(strtolower($emp['user_email'])) ?></div>
                                    <div class="sub"><?= h($emp['phone'] ?: '—') ?></div>
                                </td>
                                <td><?= h($emp['department'] ?: '—') ?></td>
                                <td><?= h($emp['position'] ?: '—') ?></td>
                                <td><?= fmtDate($emp['start_date']) ?></td>
                                <td><?= renderStatus($currentStatus) ?></td>
                                <td><?= renderQuickAccess($emp['quick_access'] ?? '') ?></td>
                                <td><?= renderActivity($emp['last_seen'] ?? null, $onlineCutoff) ?></td>
                                <td><?= fmtDateTime($emp['last_login']) ?></td>
                                <td><?= renderRole($emp['role']) ?></td>
                                <td>
                                    <div class="actions-cell">
                                        <?php if ($empId > 0): ?>
                                            <a href="admin_employee.php?id=<?= $empId ?>" class="btn btn-primary" style="padding: 6px 12px; font-size: 0.75rem;">Details</a>
                                        <?php endif; ?>
                                        <?php if ($currentStatus === ''): ?>
                                            <span class="sub">No account</span>
                                        <?php else: ?>
                                            <form method="POST" action="admin_user_status_action.php" class="form-inline"
                                                  onsubmit="return confirm('<?= $nextStatus === 'inactive' ? 'Deactivate' : 'Reactivate' ?> <?= h(strtolower($emp['username'])) ?>?<?= $nextStatus === 'inactive' ? '\n\nThey will be signed out immediately and cannot log in again until reactivated. Their record stays on file.' : '' ?>')">
                                                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                <input type="hidden" name="user_id" value="<?= (int) $emp['user_id'] ?>">
                                                <input type="hidden" name="status" value="<?= $nextStatus ?>">
                                                <input type="hidden" name="redirect" value="<?= h($returnTo) ?>">
                                                <button type="submit"
                                                        class="btn-status <?= $nextStatus === 'inactive' ? 'btn-deactivate' : 'btn-activate' ?>"
                                                        <?= $isSelf ? 'disabled title="You cannot change your own status"' : '' ?>>
                                                    <?= $nextStatus === 'inactive' ? 'Deactivate' : 'Reactivate' ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
