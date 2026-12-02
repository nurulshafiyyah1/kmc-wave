<?php
ob_start();
require_once 'auth.php';
require_once 'db.php';
require_once 'ems_status.php';
require_once 'security.php';
requireLogin();
requireQuickAccess('ems');
date_default_timezone_set('Asia/Kuala_Lumpur');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ems_view.php');
    exit;
}
requireCsrf();
$pdo = getDB();
$userId = (int) $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT * FROM employees WHERE user_id = ? LIMIT 1');
$stmt->execute([$userId]);
$employee = $stmt->fetch();
if (!$employee) {
    header('Location: ems_personal.php');
    exit;
}

if (!emsIsSubmitted($employee)) {
    header('Location: ems_personal.php');
    exit;
}
$employeeId = (int) $employee['id'];
$section = (string) ($_POST['section'] ?? '');
$validSections = ['personal', 'employment', 'family', 'education', 'esign'];
if (!in_array($section, $validSections, true)) {
    header('Location: ems_view.php');
    exit;
}
function emsViewFail(string $section, string $message): void
{
    $_SESSION['ems_view_error'] = $message;
    header('Location: ems_view.php?edit=' . urlencode($section) . '#' . $section);
    exit;
}
function emsViewDone(string $section, string $label): void
{
    $_SESSION['ems_view_saved'] = $label;
    header('Location: ems_view.php?saved=' . urlencode($section) . '#' . $section);
    exit;
}
$post = function (string $key, string $default = ''): string {
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
};
if ($section === 'personal') {
    $fullName = $post('name');
    $icNumber = $post('ic_number');
    if ($fullName === '' || $icNumber === '') {
        emsViewFail($section, 'Full Name and IC Number are required.');
    }
    $stmt = $pdo->prepare(
        'UPDATE employees SET
            full_name = ?, ic_number = ?, dob = ?, gender = ?, phone = ?, email = ?,
            citizenship = ?, nationality = ?, address = ?, negeri = ?, daerah = ?, postcode = ?,
            updated_at = NOW(), submitted_at = NOW()
         WHERE id = ?'
    );
    $stmt->execute([
        $fullName,
        $icNumber,
        $_POST['dob'] ?: null,
        emsGenderValue($_POST['gender'] ?? ''),
        $post('phone'),
        $post('email'),
        $post('citizenship') !== '' ? $post('citizenship') : null,
        $post('nationality'),
        $post('address'),
        $post('negeri'),
        $post('daerah'),
        $post('postcode'),
        $employeeId
    ]);
    emsViewDone($section, 'Personal Information');
}
if ($section === 'employment') {
    $staffId = $post('entry_number');
    $department = $post('department');
    if ($staffId === '' || $department === '') {
        emsViewFail($section, 'Staff ID and Department are required.');
    }
    $stmt = $pdo->prepare(
        'UPDATE employees SET
            staff_id = ?, department = ?, position = ?, start_date = ?, employment_type = ?, work_location = ?,
            updated_at = NOW()
         WHERE id = ?'
    );
    $stmt->execute([
        $staffId,
        $department,
        $post('position'),
        $_POST['start_date'] ?: null,
        emsEmploymentTypeValue($_POST['employment_type'] ?? ''),
        $post('work_location'),
        $employeeId
    ]);
    emsViewDone($section, 'Employment Details');
}
if ($section === 'family') {
    $stmt = $pdo->prepare('SELECT id FROM employee_family WHERE employee_id = ? LIMIT 1');
    $stmt->execute([$employeeId]);
    $familyExists = $stmt->fetch() !== false;
    $values = [
        $post('marital_status') !== '' ? $post('marital_status') : null,
        $post('spouse_name'),
        $post('spouse_ic'),
        $post('spouse_occupation'),
        $post('spouse_workplace'),
        $post('spouse_phone'),
        $post('father_name'),
        $post('father_ic'),
        $post('father_status') !== '' ? $post('father_status') : null,
        $post('father_phone'),
        $post('mother_name'),
        $post('mother_ic'),
        $post('mother_status') !== '' ? $post('mother_status') : null,
        $post('mother_phone'),
        $post('emergency_name'),
        $post('relationship') !== '' ? $post('relationship') : null,
        $post('emergency_phone')
    ];
    if ($familyExists) {
        $stmt = $pdo->prepare(
            'UPDATE employee_family SET
                marital_status = ?, spouse_name = ?, spouse_ic = ?, spouse_occupation = ?, spouse_workplace = ?, spouse_phone = ?,
                father_name = ?, father_ic = ?, father_status = ?, father_phone = ?,
                mother_name = ?, mother_ic = ?, mother_status = ?, mother_phone = ?,
                emergency_contact_name = ?, emergency_contact_relationship = ?, emergency_contact_phone = ?
             WHERE employee_id = ?'
        );
        $stmt->execute(array_merge($values, [$employeeId]));
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO employee_family (employee_id, marital_status, spouse_name, spouse_ic, spouse_occupation, spouse_workplace, spouse_phone, father_name, father_ic, father_status, father_phone, mother_name, mother_ic, mother_status, mother_phone, emergency_contact_name, emergency_contact_relationship, emergency_contact_phone)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute(array_merge([$employeeId], $values));
    }
    $pdo->prepare('DELETE FROM employee_children WHERE employee_id = ?')->execute([$employeeId]);
    $childNames = $_POST['child_name'] ?? [];
    $childIcs = $_POST['child_ic'] ?? [];
    $childDobs = $_POST['child_dob'] ?? [];
    if (is_array($childNames)) {
        $stmt = $pdo->prepare('INSERT INTO employee_children (employee_id, child_name, child_ic, child_dob) VALUES (?, ?, ?, ?)');
        foreach ($childNames as $index => $name) {
            $name = is_string($name) ? trim($name) : '';
            if ($name === '') {
                continue;
            }
            $stmt->execute([
                $employeeId,
                $name,
                is_string($childIcs[$index] ?? null) ? trim($childIcs[$index]) : '',
                (is_string($childDobs[$index] ?? null) && $childDobs[$index] !== '') ? $childDobs[$index] : null
            ]);
        }
    }
    emsViewDone($section, 'Family Information');
}
if ($section === 'education') {
    $pdo->prepare('DELETE FROM employee_education WHERE employee_id = ?')->execute([$employeeId]);
    $levels = $_POST['edu_level'] ?? [];
    $fields = $_POST['field_of_study'] ?? [];
    $institutions = $_POST['institution'] ?? [];
    $years = $_POST['grad_year'] ?? [];
    if (is_array($levels)) {
        $stmt = $pdo->prepare('INSERT INTO employee_education (employee_id, level, field_of_study, institution, year_graduated) VALUES (?, ?, ?, ?, ?)');
        foreach ($levels as $index => $level) {
            $level = is_string($level) ? trim($level) : '';
            if ($level === '') {
                continue;
            }
            $year = is_numeric($years[$index] ?? null) ? (int) $years[$index] : 0;
            $stmt->execute([
                $employeeId,
                $level,
                is_string($fields[$index] ?? null) ? trim($fields[$index]) : '',
                is_string($institutions[$index] ?? null) ? trim($institutions[$index]) : '',
                $year > 0 ? $year : null
            ]);
        }
    }
    $stmt = $pdo->prepare('UPDATE employees SET other_qualifications = ?, updated_at = NOW() WHERE id = ?');
    $stmt->execute([$post('other_qualifications'), $employeeId]);
    emsViewDone($section, 'Education');
}
if ($section === 'esign') {
    if (!emsHasAgreed($_POST)) {
        emsViewFail($section, 'You must tick the Terms & Conditions box before your e-signature and initials can be saved.');
    }
    $fullName = $post('full_name');
    $initials = $post('initials');
    $rawSignature = $post('signature_data');
    if ($fullName === '' || $initials === '' || $rawSignature === '') {
        emsViewFail($section, 'Full Name, Initials and a signature are all required.');
    }
    $signatureData = emsSanitizeSignatureData($rawSignature);
    if ($signatureData === null) {
        emsViewFail($section, 'The signature image was too large or could not be read. Please draw it again.');
    }
$refCode = substr(str_shuffle('0123456789ABCDEF'), 0, 12);
$stmt = $pdo->prepare(
    'UPDATE employees SET
        full_name = ?, initials_text = ?, esign_data = ?, signature_ref = ?, initials_font = ?,
        sign_date = ?, terms_agreed_at = NOW(),
        updated_at = NOW()
     WHERE id = ?'
);
$stmt->execute([
    $fullName,
    strtoupper($initials),
    $signatureData,
    $refCode,
    $post('initials_font', "'Brush Script MT', 'Segoe Script', cursive"),
    $post('sign_date') !== '' ? $post('sign_date') : null,
    $employeeId
]);
    emsViewDone($section, 'eSign & Initial');
}
header('Location: ems_view.php');
exit;
