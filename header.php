<?php
$isLoggedIn = isset($_SESSION['username']);
$role       = $isLoggedIn ? htmlspecialchars($_SESSION['role'] ?? '') : '';
$displayUser = '';

$profilePicSrc = '';
if ($isLoggedIn) {
    require_once __DIR__ . '/db.php';
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare('SELECT profile_picture, staff_id FROM employees WHERE user_id = ? LIMIT 1');
        $stmt->execute([$_SESSION['user_id'] ?? null]);
        $headerEmp = $stmt->fetch();
        
        $staffId = trim((string) ($headerEmp['staff_id'] ?? ($_SESSION['staff_id'] ?? '')));
        $displayUser = htmlspecialchars($staffId !== '' ? $staffId : ($_SESSION['username'] ?? ''));

        $profilePicture = trim((string) ($headerEmp['profile_picture'] ?? ''));
        if ($profilePicture !== '' && preg_match('/^emp_\d+_[0-9a-f]{16}\.(?:jpg|jpeg|png|gif|webp)$/', $profilePicture)) {
            $fullPath = __DIR__ . '/uploads/profile_pictures/' . $profilePicture;
            if (is_file($fullPath)) {
                $profilePicSrc = 'uploads/profile_pictures/' . $profilePicture . '?v=' . filemtime($fullPath);
            }
        }
    } catch (Exception $e) {
        $displayUser = htmlspecialchars($_SESSION['staff_id'] ?? ($_SESSION['username'] ?? ''));
    }
}

$currentPath = basename($_SERVER['SCRIPT_NAME'] ?? '');
$gatedPages = [
    'attendance.php','attendance_action.php',
    'ems.php','ems_personal.php','ems_employment.php','ems_family.php',
    'ems_education.php','ems_sign.php','ems_view.php','ems_success.php',
    'ems_submit.php','ems_personal_action.php','ems_employment_action.php',
    'ems_family_action.php','ems_education_action.php','ems_sign_action.php',
    'ems_view_action.php','ems_status.php',
    'admin.php','admin_attendance.php','admin_employee.php',
    'admin_employees.php',
];
$isGatedPage = in_array($currentPath, $gatedPages, true);
$showUserBlock = $isLoggedIn && $isGatedPage;
$isQuickAccess = isset($_SESSION['is_quick_access']) && $_SESSION['is_quick_access'] === true;
$showHeaderButton = !$isGatedPage;
?>
<header class="main-header">
    <div class="header-logo">
        <a href="index.php"><img src="img/kmcwave.png" alt="KMC Logo"></a>
    </div>
    <?php if ($showUserBlock && !$isQuickAccess): ?>
    <div class="header-user">
        <?php  ?>
        <?php if ($profilePicSrc !== ''): ?>
            <a href="ems_view.php" class="header-avatar-link" title="View my EMS profile">
                <img src="<?= $profilePicSrc ?>" alt="Profile picture" class="header-avatar" id="headerAvatar">
            </a>
        <?php endif; ?>
        <?php  ?>
        <div class="header-user-info">
            <a href="logout.php" class="logout-link">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                Logout
            </a>
            <strong class="header-user-name"><?php echo $displayUser; ?></strong>
            <span class="header-user-role"><?php echo $role; ?></span>
        </div>
    </div>
    <?php elseif ($showUserBlock && $isQuickAccess): ?>
    <div class="header-user">
        <a href="logout.php" class="logout-link">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
            Logout
        </a>
    </div>
    <?php elseif ($showHeaderButton): ?>
        <?php if ($isLoggedIn): ?>
        <a href="logout.php" class="logout-link">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
            Logout
        </a>
        <?php endif; ?>
    <?php endif; ?>
</header>
<script>window.KMC_CSRF_TOKEN = <?php echo json_encode(csrfToken()); ?>;</script>
    <?php if ($isLoggedIn && $currentPath !== 'index.php'): ?>
    <button id="backToTop" class="back-to-top" aria-label="Back to top">
    <svg viewBox="0 0 24 24"><path d="M12 4l-8 8h5v8h6v-8h5z"/></svg>
</button>
<script>
(function () {
    var INACTIVITY_LIMIT_MS = 30 * 60 * 1000;
    var timer;
    function goToLogout() {
        window.location.href = 'logout.php';
    }
    function resetTimer() {
        clearTimeout(timer);
        timer = setTimeout(goToLogout, INACTIVITY_LIMIT_MS);
    }
    ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'click'].forEach(function (evt) {
        document.addEventListener(evt, resetTimer, { passive: true });
    });
    resetTimer();

    var backToTop = document.getElementById('backToTop');
    if (backToTop) {
        function toggleBackToTop() {
            if (window.scrollY > 400) {
                backToTop.classList.add('visible');
            } else {
                backToTop.classList.remove('visible');
            }
        }
        window.addEventListener('scroll', toggleBackToTop);
        backToTop.addEventListener('click', function () {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }
})();
</script>
<?php endif; ?>

