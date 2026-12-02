<?php
require_once __DIR__ . '/db.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
function emsIsSubmitted($employee): bool
{
    return is_array($employee) && trim((string) ($employee['submitted_at'] ?? '')) !== '';
}

function emsRedirectIfSubmitted($employee): void
{
    if (emsIsSubmitted($employee) && !emsEsignIsExpired($employee)) {
        header('Location: ems_view.php');
        exit;
    }
}

function emsEsignIsExpired($employee): bool
{
    if (!$employee || empty($employee['sign_date'])) {
        return false;
    }
    $signYear = (int) date('Y', strtotime((string) $employee['sign_date']));
    $currentYear = (int) date('Y');
    return $signYear < $currentYear;
}
function emsEmploymentTypeValue($value): ?string
{
    $map = [
        'fulltime'    => 'Full-Time',
        'full-time'   => 'Full-Time',
        'full time'   => 'Full-Time',
        'contract'    => 'Contract',
        'intern'      => 'Intern',
    ];
    $input = strtolower(trim((string) $value));
    return $map[$input] ?? null;
}
function emsGenderValue($value): ?string
{
    $input = strtolower(trim((string) $value));
    if ($input === 'male') {
        return 'Male';
    }
    if ($input === 'female') {
        return 'Female';
    }
    return null;
}
function emsTermsStatements(): array
{
    return [
        'I confirm that all the information I have provided in this form is true, '
        . 'complete and accurate to the best of my knowledge.',
        'I understand that the e-signature and initials I provide below are my formal '
        . 'signature and will be used as such in official, administrative and legal matters.',
        'I understand that this submission is binding, and that the e-signature and '
        . 'initials I submit may be relied upon by the company and its authorised '
        . 'representatives as evidence of my agreement.',
        'I accept that any material change I make to this form after submission will be '
        . 'recorded, and that my e-signature and initials will be updated accordingly.',
    ];
}

function emsHasAgreed(array $post): bool
{
    return isset($post['agree']) && $post['agree'] === '1';
}

const EMS_SIGNATURE_MAX_BYTES = 4194304;

function emsSanitizeSignatureData($raw): ?string
{
    $data = preg_replace('/\s+/', '', trim((string) $raw));
    if ($data === '' || strlen($data) > EMS_SIGNATURE_MAX_BYTES) {
        return null;
    }
    if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/]+={0,2})$#', $data, $matches)) {
        return null;
    }
    $binary = base64_decode($matches[1], true);
    if ($binary === false || substr($binary, 0, 8) !== "\x89PNG\r\n\x1a\n") {
        return null;
    }
    return $data;
}

function employeeProfilePictureSrc($employee, $cacheBust = false): string
{
    $value = trim((string) ($employee['profile_picture'] ?? ''));
    if ($value === '' || !preg_match('/^emp_\d+_[0-9a-f]{16}\.(?:jpg|jpeg|png|gif|webp)$/', $value)) {
        return '';
    }
    if (!is_file(__DIR__ . '/uploads/profile_pictures/' . $value)) {
        return '';
    }
    $src = 'uploads/profile_pictures/' . $value;
    if ($cacheBust) {
        $src .= '?v=' . filemtime(__DIR__ . '/uploads/profile_pictures/' . $value);
    }
    return $src;
}
function emsRequiredFields()
{
    return [
        'personal' => [
            'label'  => 'Personal Information',
            'page'   => 'ems_personal.php',
            'icon'   => '&#128100;',
            'fields' => [
                'full_name' => 'Full Name',
                'ic_number' => 'IC Number',
            ],
        ],
        'employment' => [
            'label'  => 'Employment',
            'page'   => 'ems_employment.php',
            'icon'   => '&#128188;',
            'fields' => [
                'staff_id'   => 'Staff ID',
                'department' => 'Department',
                'start_date' => 'Start Date',
            ],
        ],
        'esign' => [
            'label'  => 'Initial & Sign',
            'page'   => 'ems_sign.php',
            'icon'   => '&#9997;&#65039;',
            'fields' => [
                'initials_text' => 'Initials',
                'esign_data'    => 'Signature',
            ],
        ],
    ];
}
function emsOptionalSections()
{
    return [
        'family' => [
            'label' => 'Family',
            'page'  => 'ems_family.php',
            'icon'  => '&#128106;',
        ],
        'education' => [
            'label' => 'Education',
            'page'  => 'ems_education.php',
            'icon'  => '&#127891;',
        ],
    ];
}
function emsSectionStatus(PDO $pdo, array $employee)
{
    if (!$employee) {
        return [];
    }
    $employeeId = (int) $employee['id'];
    $status = [];
    foreach (emsRequiredFields() as $key => $section) {
        $missing = [];
        foreach ($section['fields'] as $field => $label) {
            $value = $employee[$field] ?? null;
            if ($value === null || trim((string) $value) === '') {
                $missing[] = $label;
            }
        }
        $status[$key] = [
            'label'    => $section['label'],
            'page'     => $section['page'],
            'icon'     => $section['icon'],
            'required' => true,
            'done'     => $missing === [],
            'missing'  => $missing,
        ];
    }
    $stmt = $pdo->prepare('SELECT id FROM employee_family WHERE employee_id = ? LIMIT 1');
    $stmt->execute([$employeeId]);
    $familySaved = $stmt->fetch() !== false;
    $status['family'] = [
        'label'    => 'Family',
        'page'     => 'ems_family.php',
        'icon'     => '&#128106;',
        'required' => false,
        'done'     => $familySaved,
        'missing'  => $familySaved ? [] : ['Not saved yet (optional)'],
    ];
    $stmt = $pdo->prepare('SELECT id FROM employee_education WHERE employee_id = ? LIMIT 1');
    $stmt->execute([$employeeId]);
    $educationSaved = $stmt->fetch() !== false
        || trim((string) ($employee['other_qualifications'] ?? '')) !== '';
    $status['education'] = [
        'label'    => 'Education',
        'page'     => 'ems_education.php',
        'icon'     => '&#127891;',
        'required' => false,
        'done'     => $educationSaved,
        'missing'  => $educationSaved ? [] : ['Not saved yet (optional)'],
    ];
    return $status;
}
function emsIsReadyForPreview(array $status)
{
    foreach ($status as $section) {
        if ($section['required'] && !$section['done']) {
            return false;
        }
    }
    return true;
}
function emsIncompleteSections(array $status)
{
    $incomplete = [];
    foreach ($status as $section) {
        if ($section['required'] && !$section['done']) {
            $incomplete[] = $section;
        }
    }
    return $incomplete;
}
function emsLoadStatus(PDO $pdo, $userId)
{
    $stmt = $pdo->prepare('SELECT * FROM employees WHERE user_id = ? LIMIT 1');
    $stmt->execute([(int) $userId]);
    $employee = $stmt->fetch();
    if ($employee) {
        return [
            'employee' => $employee,
            'status'   => emsSectionStatus($pdo, $employee),
        ];
    }
    $placeholder = ['id' => 0];
    foreach (emsRequiredFields() as $section) {
        foreach (array_keys($section['fields']) as $field) {
            $placeholder[$field] = null;
        }
    }
    $placeholder['other_qualifications'] = null;
    return [
        'employee' => null,
        'status'   => emsSectionStatus($pdo, $placeholder),
    ];
}
function emsRequiredFieldErrors(array $employee)
{
    $required = [
        'full_name'    => 'Personal: Full Name is required',
        'ic_number'    => 'Personal: IC Number is required',
        'staff_id'     => 'Employment: Staff ID is required',
        'department'   => 'Employment: Department is required',
        'start_date'   => 'Employment: Start Date is required',
        'esign_data'   => 'Signature: Please provide your signature',
        'initials_text'=> 'Signature: Initials are required',
    ];
    $errors = [];
    foreach ($required as $field => $message) {
        $value = $employee[$field] ?? null;
        if ($value === null || trim((string) $value) === '') {
            $errors[] = $message;
        }
    }
    return $errors;
}
function emsMarkSubmitted(PDO $pdo, array $employee)
{
    $submittedAt = date('Y-m-d H:i:s');
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'UPDATE employees SET
                updated_at = NOW(),
                submitted_at = ?,
                status = "submitted"
             WHERE id = ?'
        );
        $stmt->execute([$submittedAt, (int) $employee['id']]);
        $pdo->commit();
        return ['ok' => true, 'submitted_at' => $submittedAt];
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('[ems] could not mark the form as submitted: ' . $e->getMessage());
        return ['ok' => false, 'submitted_at' => null];
    }
}
