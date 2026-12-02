<?php
declare(strict_types=1);

require_once __DIR__ . '/pdf_builder.php';

function employeeRegistrationPdf(
    array $employee,
    array $family,
    array $children,
    array $education,
    array $account,
    string $accountNotice = '',
    string $accountNoticeType = 'success'
): string {
    $fullName = trim((string) ($employee['full_name'] ?? ''));
    $staffId = (string) ($employee['staff_id'] ?? '');
    $generated = date('d M Y, g:i A');

$pdf = new PdfBuilder();
    $pdf->startDocument(
        'Employee Information',
        ($fullName !== '' ? $fullName : 'Unnamed employee')
            . ($staffId !== '' ? '   |   Staff ID: ' . $staffId : ''),
        'Employee Information   -   Generated ' . $generated
    );

    $pdf->sectionTitle('Account Access');
    if ($accountNotice !== '') {
        $isError = $accountNoticeType === 'error';
        $pdf->notice(
            $accountNotice,
            $isError ? PdfBuilder::COLOR_DANGER_BG : PdfBuilder::COLOR_OK_BG,
            $isError ? PdfBuilder::COLOR_DANGER : PdfBuilder::COLOR_OK,
            $isError ? PdfBuilder::COLOR_DANGER : PdfBuilder::COLOR_OK
        );
    }
    if (empty($account)) {
        $pdf->paragraph(
            'No sign-in account is linked to this employee record.',
            'F3',
            9.5,
            13,
            PdfBuilder::COLOR_MUTED,
            true
        );
    } else {
        $pdf->fieldGrid([
            ['label' => 'Status', 'value' => (string) ($account['status'] ?? '')],
            ['label' => 'Role', 'value' => ucfirst((string) ($account['role'] ?? ''))],
            ['label' => 'Username', 'value' => (string) ($account['username'] ?? '')],
            ['label' => 'Email', 'value' => (string) ($account['email'] ?? '')],
            ['label' => 'Last Login', 'value' => pdfDateTime($account['last_login'] ?? null)],
            ['label' => 'Last Seen', 'value' => pdfDateTime($account['last_seen'] ?? null)],
            ['label' => 'Registered', 'value' => pdfDate($account['created_at'] ?? null)],
        ]);
        $pdf->paragraph(
            'Account status is managed by an administrator from the User Accounts page.',
            'F3',
            8.5,
            11,
            PdfBuilder::COLOR_MUTED,
            true
        );
    }

    $pdf->sectionTitle('Personal Information');
    $photoBinary = employeeProfilePngBytes($employee);
    if ($photoBinary !== '') {
        $pdf->profilePhotoBlock($photoBinary, 'Profile Photo');
    }
$pdf->fieldGrid(pdfFields($employee, [
        'Full Name'     => 'full_name',
        'Staff ID'      => 'staff_id',
        'IC Number'     => 'ic_number',
        'Date of Birth' => ['dob', 'date'],
        'Gender'        => 'gender',
        'Phone'         => 'phone',
        'Email'         => 'email',
        'Citizenship'   => 'citizenship',
        'Nationality'   => 'nationality',
        'Negeri'        => 'negeri',
        'Daerah'        => 'daerah',
        'Address'       => 'address',
    ], ['address'], ['email']));

    $pdf->sectionTitle('Employment Information');
$pdf->fieldGrid(pdfFields($employee, [
        'Department'      => 'department',
        'Position'        => 'position',
        'Start Date'      => ['start_date', 'date'],
        'Employment Type' => 'employment_type',
        'Work Location'   => 'work_location',
        'Created At'      => ['created_at', 'date'],
        'Updated At'      => ['updated_at', 'date'],
    ]));

$pdf->sectionTitle('Family Information');
    if (empty($family)) {
        $pdf->emptyLine('No family information submitted.');
    } else {
        foreach ([
            'Marital Status'    => ['Marital Status' => 'marital_status'],
            'Spouse'            => ['Name' => 'spouse_name', 'IC Number' => 'spouse_ic', 'Phone' => 'spouse_phone'],
            'Father'            => ['Name' => 'father_name', 'IC Number' => 'father_ic', 'Status' => 'father_status', 'Phone' => 'father_phone'],
            'Mother'            => ['Name' => 'mother_name', 'IC Number' => 'mother_ic', 'Status' => 'mother_status', 'Phone' => 'mother_phone'],
            'Emergency Contact' => ['Name' => 'emergency_contact_name', 'Relationship' => 'emergency_contact_relationship', 'Phone' => 'emergency_contact_phone'],
        ] as $category => $fields) {
            $pdf->subTitle((string) $category);
            $pdf->fieldGrid(pdfFields($family, $fields));
        }
    }

$pdf->sectionTitle('Children');
    if (!$children) {
        $pdf->emptyLine('No children information submitted.');
    } else {
        foreach ($children as $child) {
            $pdf->recordRow([
                'Name' => pdfValueTitleCase($child['child_name'] ?? null),
                'IC'   => pdfValue($child['child_ic'] ?? null),
                'DOB'  => pdfDate($child['child_dob'] ?? null),
            ]);
        }
    }

$pdf->sectionTitle('Education');
    if (!$education) {
        $pdf->emptyLine('No education information submitted.');
    } else {
        foreach ($education as $record) {
            $pdf->recordRow([
                'Level'       => pdfValueTitleCase($record['level'] ?? null),
                'Field'       => pdfValueTitleCase($record['field_of_study'] ?? null),
                'Institution' => pdfValueTitleCase($record['institution'] ?? null),
                'Year'        => pdfValue($record['year_graduated'] ?? null),
            ]);
        }
    }

    $pdf->sectionTitle('eSign & Initial');
    $pdf->signatureBlock(esignPngBytes($employee), (string) ($employee['initials_text'] ?? ''));
    if (!empty($employee['signature_ref'])) {
        $pdf->paragraph(
            'Signature reference: ' . (string) $employee['signature_ref'],
            'F1',
            9,
            12,
            PdfBuilder::COLOR_MUTED
        );
    }
    $pdf->paragraph(
        'Generated from the employee management system on ' . $generated . '.',
        'F3',
        8.5,
        11,
        PdfBuilder::COLOR_MUTED,
        true
    );

    return $pdf->render();
}

function employeeInformationPdfFilename(array $employee, int $employeeId): string
{
    $fullName = trim((string) ($employee['full_name'] ?? ''));
    $slug = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $fullName !== '' ? $fullName : 'profile'));
    $slug = trim($slug, '-');
    return 'employee-' . $employeeId . '-information-' . $slug . '.pdf';
}

function esignPngBytes(array $employee): string
{
    $signatureData = trim((string) ($employee['esign_data'] ?? ''));
    if (preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/\s=]+)$/', $signatureData, $matches)) {
        $decoded = base64_decode((string) preg_replace('/\s+/', '', $matches[1]), true);
        if ($decoded !== false && substr($decoded, 0, 8) === "\x89PNG\r\n\x1a\n") {
            return $decoded;
        }
    }
    return '';
}

function employeeProfilePngBytes(array $employee): string
{
    $filename = trim((string) ($employee['profile_picture'] ?? ''));
    if ($filename === '') {
        return '';
    }
    $path = __DIR__ . '/uploads/profile_pictures/' . $filename;
    if (!is_file($path)) {
        return '';
    }
    $info = @getimagesize($path);
    if ($info === false) {
        return '';
    }
    $width = $info[0];
    $height = $info[1];
    $mime = $info['mime'] ?? '';
    $source = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($path),
        'image/png'  => @imagecreatefrompng($path),
        'image/gif'  => @imagecreatefromgif($path),
        'image/webp' => @imagecreatefromwebp($path),
        default => false,
    };
    if ($source === false) {
        return '';
    }
    $maxEdge = 360;
    if ($width > $maxEdge || $height > $maxEdge) {
        $ratio = min($maxEdge / $width, $maxEdge / $height);
        $newWidth = max(1, (int) round($width * $ratio));
        $newHeight = max(1, (int) round($height * $ratio));
        $resized = imagecreatetruecolor($newWidth, $newHeight);
        if ($resized === false) {
            imagedestroy($source);
            return '';
        }
        $white = imagecolorallocate($resized, 255, 255, 255);
        imagefilledrectangle($resized, 0, 0, $newWidth, $newHeight, $white);
        imagealphablending($resized, true);
        imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        imagedestroy($source);
        $source = $resized;
    }
    ob_start();
    imagepng($source);
    $pngBinary = ob_get_clean() ?: '';
    imagedestroy($source);
    return $pngBinary;
}

function pdfValue($value): string
{
    return ($value === null || $value === '') ? '-' : (string) $value;
}

function pdfValueTitleCase($value, $isExcluded = false): string
{
    if ($value === null || $value === '') {
        return '-';
    }
    $str = (string) $value;
    if ($isExcluded) {
        return strtolower($str);
    }
    return ucwords(strtolower($str));
}

function pdfDate($value): string
{
    if (!$value) {
        return '-';
    }
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? (string) $value : date('d M Y', $timestamp);
}

function pdfDateTime($value): string
{
    if (!$value) {
        return '-';
    }
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? (string) $value : date('d M Y, g:i A', $timestamp);
}

function pdfFields(array $record, array $fields, array $fullWidth = [], array $excludeTitleCase = []): array
{
    $items = [];
    foreach ($fields as $label => $field) {
        if (is_array($field)) {
            [$key, $type] = $field;
            $value = $type === 'date' ? pdfDate($record[$key] ?? null) : $record[$key] ?? null;
        } else {
            $key = $field;
            $value = $record[$field] ?? null;
        }
        $items[] = [
            'label' => (string) $label,
            'value' => pdfValueTitleCase($value, in_array($key, $excludeTitleCase, true)),
            'span' => in_array($key, $fullWidth, true) ? 2 : 1,
        ];
    }
    return $items;
}
