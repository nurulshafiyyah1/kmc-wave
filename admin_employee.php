<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/ems_status.php';
require_once __DIR__ . '/employee_pdf.php';
requireLogin();
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: index.php');
    exit;
}
$pdo = getDB();
$employeeId = (int) filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$employeeId) {
    header('Location: admin.php');
    exit;
}
$stmt = $pdo->prepare('SELECT * FROM employees WHERE id = ? LIMIT 1');
$stmt->execute([$employeeId]);
$employee = $stmt->fetch();
if (!$employee) {
    header('Location: admin.php');
    exit;
}
$family = fetchOne($pdo, 'SELECT * FROM employee_family WHERE employee_id = ? LIMIT 1', [$employeeId]);
$children = fetchAll($pdo, 'SELECT * FROM employee_children WHERE employee_id = ? ORDER BY id', [$employeeId]);
$education = fetchAll($pdo, 'SELECT * FROM employee_education WHERE employee_id = ? ORDER BY id', [$employeeId]);
$account = fetchOne(
    $pdo,
    'SELECT u.id, u.username, u.email, u.role, u.status, u.last_login, u.created_at,
            (SELECT MAX(s.last_seen) FROM user_sessions s WHERE s.user_id = u.id) AS last_seen
     FROM users u WHERE u.id = ? LIMIT 1',
    [(int) $employee['user_id']]
);
$accountNotice = '';
$accountNoticeType = 'success';
if (isset($_GET['msg']) && $_GET['msg'] !== '') {
    $accountNotice = (string) $_GET['msg'];
    $accountNoticeType = ($_GET['type'] ?? '') === 'error' ? 'error' : 'success';
}
$isSelfAccount = (int) ($account['id'] ?? 0) === (int) ($_SESSION['user_id'] ?? 0);
$download = $_GET['download'] ?? '';
if ($download === 'esign') {
    handleEsignDownload($employee, $employeeId);
}
if ($download === 'initial') {
    handleInitialDownload($employee, $employeeId);
}
if ($download === 'pdf') {
    handlePdfDownload($employee, $family, $children, $education, $employeeId);
}
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}
function displayValue($value, $excludeTitleCase = false): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    $str = (string) $value;
    if ($excludeTitleCase) {
        return e(strtolower($str));
    }
    return e(ucwords(strtolower($str)));
}
function displayDate($value): string
{
    if (!$value) {
        return '—';
    }
    $ts = strtotime($value);
    return $ts === false ? e($value) : date('d M Y', $ts);
}
function displayDateTime($value): string
{
    if (!$value) {
        return '—';
    }
    $ts = strtotime($value);
    return $ts === false ? e($value) : date('d M Y, g:i A', $ts);
}
function fetchOne(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch() ?: [];
}
function fetchAll(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}
function handleEsignDownload(array $employee, int $employeeId): void
{
    $signatureBinary = esignPngBytes($employee);
    if ($signatureBinary === '') {
        http_response_code(404);
        exit('A valid PNG signature was not found for this employee.');
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: image/png');
    header('Content-Disposition: attachment; filename="employee-' . $employeeId . '-esign.png"');
    header('Content-Length: ' . strlen($signatureBinary));
    header('X-Content-Type-Options: nosniff');
    echo $signatureBinary;
    exit;
}
function handleInitialDownload(array $employee, int $employeeId): void
{
    $initials = e($employee['initials_text'] ?? '');
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: image/svg+xml; charset=UTF-8');
    header('Content-Disposition: attachment; filename="employee-' . $employeeId . '-initial.svg"');
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="220" viewBox="0 0 600 220">';
    echo '<rect width="600" height="220" fill="white"/>';
    echo '<text x="300" y="145" text-anchor="middle" font-family="Brush Script MT, Segoe Script, cursive" font-size="90" font-style="italic" fill="var(--brand)">' . $initials . '</text>';
    echo '</svg>';
    exit;
}
function handlePdfDownload(array $employee, array $family, array $children, array $education, int $employeeId): void
{
    global $account, $accountNotice, $accountNoticeType;

    $body = employeeRegistrationPdf(
        $employee,
        $family,
        $children,
        $education,
        $account,
        $accountNotice,
        $accountNoticeType
    );
    $filename = employeeInformationPdfFilename($employee, $employeeId);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($body));
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    echo $body;
    exit;
}
function profilePictureSrc(array $employee): string
{
    $value = trim((string) ($employee['profile_picture'] ?? ''));
    if ($value === '') {
        return '';
    }
    $path = __DIR__ . '/uploads/profile_pictures/' . $value;
    if (!is_file($path)) {
        return '';
    }
    return 'uploads/profile_pictures/' . $value;
}
$personalFields = [
    'Full Name'       => 'full_name',
    'Staff ID'        => 'staff_id',
    'IC Number'       => 'ic_number',
    'Date of Birth'   => ['dob', 'date'],
    'Gender'          => 'gender',
    'Phone'           => 'phone',
    'Email'           => 'email',
    'Citizenship'     => 'citizenship',
    'Nationality'     => 'nationality',
    'State'          => 'negeri',
    'District'       => 'daerah',
    'Address'         => 'address',
];
$employmentFields = [
    'Department'       => 'department',
    'Position'         => 'position',
    'Start Date'       => ['start_date', 'date'],
    'Employment Type'  => 'employment_type',
    'Work Location'    => 'work_location',
    'Created At'       => ['created_at', 'date'],
    'Updated At'       => ['updated_at', 'date'],
];
function renderField(string $label, $value, $excludeTitleCase = false): void
{
    $display = is_string($value) && str_starts_with($value, 'data:image/') ? $value : displayValue($value, $excludeTitleCase);
    echo '<div class="field"><label>' . e($label) . '</label><div>' . $display . '</div></div>';
}
function renderFields(array $employee, array $fields): void
{
    foreach ($fields as $label => $field) {
        if (is_array($field)) {
            [$key, $type] = $field;
            $value = $type === 'date' ? displayDate($employee[$key] ?? null) : $employee[$key] ?? null;
        } else {
            $key = $field;
            $value = $employee[$field] ?? null;
        }

        $exclude = in_array($key, ['email', 'username'], true);
        renderField($label, $value, $exclude);
    }
}
function renderRecord(array $data, array $fields): void
{
    $parts = [];
    foreach ($fields as $label => $key) {
        $val = $data[$key] ?? null;
        if ($key === 'child_dob' || $key === 'year_graduated') {
            $val = $key === 'child_dob' ? displayDate($val) : $val;
        }
        
        $exclude = in_array($key, ['email', 'username'], true);
        $parts[] = '<strong>' . e($label) . '</strong> ' . displayValue($val, $exclude);
    }
    echo '<div class="record">' . implode(' · ', $parts) . '</div>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Details - Admin</title>
    <link rel="stylesheet" href="css/style.css?v=15">
    <style>
        body { background: var(--surface); color: var(--text); font-family: Arial, sans-serif;
               display: flex; flex-direction: column; min-height: 100vh; margin: 0; }
        main.detail-wrap { flex: 1 0 auto; }
        .main-header { width: 100%; }
        .detail-wrap { width: 100%; max-width: none; margin: 30px 0; padding: 0 20px; }
        .detail-header { display: flex; justify-content: space-between; align-items: center; gap: 20px; margin-bottom: 22px; }
        .detail-header h1 { margin: 0 0 6px; }
        .detail-header p { margin: 0; color: var(--muted); }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; }
        .btn { display: inline-block; padding: 10px 16px; border-radius: 9px; text-decoration: none; font-weight: 700; }
        .btn-primary { color: #fff; background: var(--primary); }
        .btn-secondary { color: var(--text); background: var(--border); }
        .section { background: #fff; border: 1px solid var(--border); border-radius: 8px; padding: 24px; margin-bottom: 20px; box-shadow: 0 1px 5px rgba(30, 45, 72, 0.06); }
        .section h2 { margin: 0 0 18px; padding-bottom: 10px; border-bottom: 2px solid var(--border); font-size: 1.2rem; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
        .field label { display: block; margin-bottom: 5px; color: var(--muted); font-size: 0.75rem; font-weight: 700; text-transform: uppercase; }
        .field div { padding: 10px 12px; background: var(--surface); border: 1px solid var(--border); border-radius: 8px; overflow-wrap: anywhere; }
        .records { display: grid; gap: 12px; }
        .record { padding: 16px; background: var(--surface); border: 1px solid var(--border); border-radius: 6px; }
        .signature-box { display: flex; flex-wrap: wrap; align-items: center; gap: 30px; }
        .signature { min-width: 280px; min-height: 130px; display: grid; place-items: center; background: #fff; border: 2px solid var(--brand-accent); border-radius: 6px; padding: 12px; }
        .signature img { max-width: 100%; max-height: 100px; }
        .initial { font-family: "Brush Script MT", "Segoe Script", cursive; font-size: 2.5rem; font-style: italic; }
        .empty { color: var(--muted); font-style: italic; }
        .account-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 14px; }
        .badge { display: inline-block; padding: 5px 14px; border-radius: 3px; font-size: 0.8rem; font-weight: 700; }
        .badge.active { background: var(--ok-bg); color: var(--ok-hover); border: 1px solid var(--ok-border); }
        .badge.inactive { background: var(--danger-bg); color: var(--danger); border: 1px solid var(--danger-border); }
        .role-badge { display: inline-block; padding: 5px 12px; border-radius: 3px; font-size: 0.78rem; font-weight: 700; text-transform: capitalize; }
        .role-badge.admin { background: var(--info-bg); color: var(--primary); }
        .role-badge.staff { background: var(--surface); color: var(--muted); }
        .btn-status { padding: 10px 18px; border-radius: 4px; cursor: pointer; font-weight: 700; font-size: 0.9rem; border: 1px solid transparent; }
        .btn-deactivate { background: var(--danger-bg); color: var(--danger); border-color: var(--danger-border); }
        .btn-deactivate:hover { background: var(--danger); color: #fff; }
        .btn-activate { background: var(--ok-bg); color: var(--ok-hover); border-color: var(--ok-border); }
        .btn-activate:hover { background: var(--ok); color: #fff; }
        .btn-status:disabled { opacity: 0.45; cursor: not-allowed; }
        .notice { padding: 13px 16px; border-radius: 6px; margin-bottom: 16px; font-size: 0.9rem; font-weight: 600; }
        .notice.success { background: var(--ok-bg); color: var(--ok-hover); border: 1px solid var(--ok-border); }
        .notice.error { background: var(--danger-bg); color: var(--danger); border: 1px solid var(--danger-border); }
        .profile-photo-section { display: flex; flex-wrap: wrap; align-items: center; gap: 24px; margin-bottom: 22px; }
        .profile-photo-frame { width: 112px; aspect-ratio: 3 / 4; border-radius: 6px; overflow: hidden;
                               border: 3px solid var(--border); background: var(--surface); flex-shrink: 0;
                               display: flex; align-items: center; justify-content: center; }
        .profile-photo-frame img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .profile-photo-placeholder { color: var(--muted); font-size: 0.85rem; font-style: italic; text-align: center; padding: 20px; }
        .profile-photo-actions { display: flex; flex-direction: column; gap: 10px; }
    </style>
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>
<main class="detail-wrap">
    <div class="detail-header">
        <div>
            <h1><?= e($employee['full_name']) ?></h1>
            <p>Staff ID: <?= e($employee['staff_id']) ?></p>
        </div>
        <div class="actions">
            <a class="btn btn-primary" href="admin_employee.php?id=<?= $employeeId ?>&download=pdf">Download PDF</a>
            <a class="btn btn-secondary" href="admin.php">&larr; Back to Admin</a>
        </div>
    </div>
    <section class="section">
        <h2>Account Access</h2>
        <?php if ($accountNotice !== ''): ?>
            <div class="notice <?= e($accountNoticeType) ?>"><?= e($accountNotice) ?></div>
        <?php endif; ?>
        <?php if (empty($account)): ?>
            <div class="empty">No sign-in account is linked to this employee record.</div>
        <?php else: ?>
            <?php
            $accountActive = ($account['status'] ?? '') === 'active';
            $nextStatus = $accountActive ? 'inactive' : 'active';
            ?>
            <div class="account-head">
                <span class="badge <?= $accountActive ? 'active' : 'inactive' ?>">
                    <?= $accountActive ? 'Active' : 'Inactive' ?>
                </span>
                <strong>@<?= e(strtolower($account['username'])) ?></strong>
                <span class="role-badge <?= ($account['role'] ?? '') === 'admin' ? 'admin' : 'staff' ?>"><?= e($account['role'] ?? '—') ?></span>
            </div>
            <div class="grid">
                <?php
                $accountFields = [
                    'Username'   => ['value' => $account['username'] ?? null, 'excludeTitleCase' => true],
                    'Email'      => ['value' => $account['email'] ?? null, 'excludeTitleCase' => true],
                    'Role'       => ucfirst((string) ($account['role'] ?? '')),
                    'Last Login' => displayDateTime($account['last_login'] ?? null),
                    'Last Seen'  => displayDateTime($account['last_seen'] ?? null),
                    'Registered' => displayDate($account['created_at'] ?? null),
                ];
                foreach ($accountFields as $label => $field) {
                    if (is_array($field)) {
                        $value = $field['value'] ?? null;
                        $exclude = $field['excludeTitleCase'] ?? false;
                        renderField($label, $value, $exclude);
                    } else {
                        renderField($label, $field);
                    }
                }
                ?>
            </div>
            <div class="account-actions" style="margin-top: 20px;">
                <form method="POST" action="admin_user_status_action.php" style="display: inline;"
                      onsubmit="return confirm('<?= $nextStatus === 'inactive' ? 'Mark as retired/resigned' : 'Reactivate' ?> <?= e(strtolower($account['username'])) ?>?<?= $nextStatus === 'inactive' ? '\n\nThey will be signed out immediately and cannot log in again until reactivated. Their record stays on file.' : '' ?>')">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="user_id" value="<?= (int) $account['id'] ?>">
                    <input type="hidden" name="status" value="<?= e($nextStatus) ?>">
                    <input type="hidden" name="redirect" value="/admin_employee.php?id=<?= $employeeId ?>">
                    <button type="submit"
                            class="btn-status <?= $nextStatus === 'inactive' ? 'btn-deactivate' : 'btn-activate' ?>"
                            <?= $isSelfAccount ? 'disabled title="You cannot change your own status"' : '' ?>>
                        <?= $nextStatus === 'inactive' ? 'Mark as Retired / Resigned' : 'Reactivate Account' ?>
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </section>
    <section class="section">
        <h2>Personal Information</h2>
        <?php
        $picSrc = profilePictureSrc($employee);
        $picCacheBust = $picSrc !== '' ? '?v=' . filemtime(__DIR__ . '/' . $picSrc) : '';
        ?>
        <div class="profile-photo-section">
            <div class="profile-photo-frame">
                <?php if ($picSrc !== ''): ?>
                    <img src="<?= e($picSrc . $picCacheBust) ?>" alt="Profile photo of <?= e($employee['full_name']) ?>">
                <?php else: ?>
                    <div class="profile-photo-placeholder">No photo uploaded</div>
                <?php endif; ?>
            </div>
        </div>
        <div class="grid">
            <?php renderFields($employee, $personalFields); ?>
        </div>
    </section>
    <section class="section">
        <h2>Employment Information</h2>
        <div class="grid">
            <?php renderFields($employee, $employmentFields); ?>
        </div>
    </section>
    <section class="section">
        <h2>Family Information</h2>
        <?php if (!empty($family)): ?>
            <?php
            $familyCategories = [
                'Marital Status' => [
                    'Marital Status' => 'marital_status',
                ],
                'Spouse' => [
                    'Name'        => 'spouse_name',
                    'IC Number'   => 'spouse_ic',
                    'Phone'       => 'spouse_phone',
                ],
                'Father' => [
                    'Name'        => 'father_name',
                    'IC Number'   => 'father_ic',
                    'Status'      => 'father_status',
                    'Phone'       => 'father_phone',
                ],
                'Mother' => [
                    'Name'        => 'mother_name',
                    'IC Number'   => 'mother_ic',
                    'Status'      => 'mother_status',
                    'Phone'       => 'mother_phone',
                ],
                'Emergency Contact' => [
                    'Name'         => 'emergency_contact_name',
                    'Relationship' => 'emergency_contact_relationship',
                    'Phone'        => 'emergency_contact_phone',
                ],
            ];
            ?>
            <?php foreach ($familyCategories as $category => $fields): ?>
                <h3 style="margin: 20px 0 10px; color: var(--text); border-bottom: 1px solid var(--border); padding-bottom: 6px;"><?= e($category) ?></h3>
                <div class="grid">
                    <?php foreach ($fields as $label => $key): ?>
                        <div class="field"><label><?= e($label) ?></label><div><?= displayValue($family[$key] ?? null, in_array($key, ['email', 'username'], true)) ?></div></div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p class="empty">No family information submitted.</p>
        <?php endif; ?>
    </section>
    <section class="section">
        <h2>Children</h2>
        <?php if ($children): ?>
            <div class="records">
                <?php foreach ($children as $child): ?>
                    <?php renderRecord($child, ['Name' => 'child_name', 'IC' => 'child_ic', 'DOB' => 'child_dob']); ?>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="empty">No children information submitted.</p>
        <?php endif; ?>
    </section>
    <section class="section">
        <h2>Education</h2>
        <?php if ($education): ?>
            <div class="records">
                <?php foreach ($education as $record): ?>
                    <?php renderRecord($record, ['Level' => 'level', 'Field' => 'field_of_study', 'Institution' => 'institution', 'Year' => 'year_graduated']); ?>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="empty">No education information submitted.</p>
        <?php endif; ?>
    </section>
    <section class="section">
        <h2>eSign & Initial</h2>
        <div class="signature-box">
            <div>
                <p><strong>Signature</strong></p>
                <div class="signature">
                    <?php if (!empty($employee['esign_data'])): ?>
                        <img src="<?= e($employee['esign_data']) ?>" alt="Employee signature">
                    <?php else: ?>
                        <span class="empty">No signature submitted</span>
                    <?php endif; ?>
                </div>
                <?php if (!empty($employee['esign_data'])): ?>
                    <a class="btn btn-primary" style="margin-top: 12px;" href="admin_employee.php?id=<?= $employeeId ?>&download=esign">Download eSign (PNG)</a>
                <?php endif; ?>
            </div>
            <div>
                <p><strong>Initial</strong></p>
                <div class="signature initial"><?= e($employee['initials_text'] ?? '—') ?></div>
                <a class="btn btn-primary" style="margin-top: 12px;" href="admin_employee.php?id=<?= $employeeId ?>&download=initial">Download Initial</a>
            </div>
        </div>
        <?php if (!empty($employee['signature_ref'])): ?>
            <p>Signature reference: <?= e($employee['signature_ref']) ?></p>
        <?php endif; ?>
    </section>
</main>
</body>
</html>


