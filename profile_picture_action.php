<?php
ob_start();
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);

set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) {
            ob_end_clean();
            header('Content-Type: application/json');
        }
        echo json_encode([
            'success' => false,
            'message' => 'Server error: ' . ($error['message'] ?? 'Unknown fatal error') . ' in ' . ($error['file'] ?? 'unknown') . ':' . ($error['line'] ?? '?'),
        ]);
        exit;
    }
});

require_once 'auth.php';
require_once 'db.php';
require_once 'ems_status.php';
require_once 'security.php';
requireLogin();
date_default_timezone_set('Asia/Kuala_Lumpur');

const PROFILE_PIC_MAX_BYTES = 2 * 1024 * 1024;
const PROFILE_PIC_MAX_EDGE = 360;
const PROFILE_PIC_DIR = __DIR__ . '/uploads/profile_pictures';
const PROFILE_PIC_ALLOWED_MIMES = [
    'image/jpeg' => true,
    'image/png'  => true,
    'image/gif'  => true,
    'image/webp' => true,
    'image/heic' => true,
    'image/heif' => true,
];
const PROFILE_PIC_MIME_TO_EXT = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ems_view.php');
    exit;
}
$isAjax = isset($_POST['ajax']) && $_POST['ajax'] === '1';
requireCsrf($isAjax);
$return = in_array($_POST['return'] ?? '', ['ems_personal.php', 'ems_view.php'], true)
    ? $_POST['return']
    : 'ems_view.php';

function picFlash(string $kind, string $message, string $return): void
{
    $_SESSION['ems_view_saved'] = 'Profile picture';
    header('Location: ' . $return);
    exit;
}

function picJsonResponse(bool $success, string $message, string $imageUrl = ''): void
{
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json');
    }
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'image_url' => $imageUrl
    ]);
    exit;
}

try {
    $pdo = getDB();
$userId = (int) $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT id, profile_picture FROM employees WHERE user_id = ? LIMIT 1');
$stmt->execute([$userId]);
$employee = $stmt->fetch();
if (!$employee) {
    if ($isAjax) picJsonResponse(false, 'Please complete your personal information first (including Staff ID).');
    picFlash('err', 'Please complete your personal information first (including Staff ID).', $return);
}
$employeeId = (int) $employee['id'];
$oldPicture = (string) ($employee['profile_picture'] ?? '');

function saveProfilePicture(string $sourcePath, string $mime, string $destination): bool
{
    if (extension_loaded('imagick') && class_exists('Imagick')) {
        try {
            $imagick = new Imagick();
            $imagick->setBackgroundColor(new ImagickPixel('white'));
            $imagick->readImage($sourcePath);
            $imagick->setFirstIterator();
            $imagick = $imagick->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            $imagick->setImageColorSpace(Imagick::COLORSPACE_SRGB);
            $imagick->setImageType(Imagick::IMGTYPE_TRUECOLOR);
            $imagick->stripImage();
            $width = $imagick->getImageWidth();
            $height = $imagick->getImageHeight();
            if ($width > PROFILE_PIC_MAX_EDGE || $height > PROFILE_PIC_MAX_EDGE) {
                $ratio = min(PROFILE_PIC_MAX_EDGE / $width, PROFILE_PIC_MAX_EDGE / $height);
                $imagick->resizeImage(
                    max(1, (int) round($width * $ratio)),
                    max(1, (int) round($height * $ratio)),
                    Imagick::FILTER_LANCZOS,
                    1
                );
            }
            $imagick->setImageFormat('jpeg');
            $imagick->setImageCompressionQuality(85);
            $imagick->writeImage($destination);
            $imagick->clear();
            $imagick->destroy();
            return true;
        } catch (Throwable $e) {
            error_log('[profile_picture] imagick conversion failed: ' . $e->getMessage());
        }
    }

    $size = @getimagesize($sourcePath);
    if ($size === false) {
        return false;
    }
    [$width, $height] = $size;
    if ($width <= PROFILE_PIC_MAX_EDGE && $height <= PROFILE_PIC_MAX_EDGE) {

    }
    $source = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($sourcePath),
        'image/png'  => @imagecreatefrompng($sourcePath),
        'image/gif'  => @imagecreatefromgif($sourcePath),
        'image/webp' => @imagecreatefromwebp($sourcePath),
        default => false,
    };
    if ($source === false) {
        return false;
    }
    $ratio = min(PROFILE_PIC_MAX_EDGE / $width, PROFILE_PIC_MAX_EDGE / $height);
    $newWidth = max(1, (int) round($width * $ratio));
    $newHeight = max(1, (int) round($height * $ratio));
    $resized = imagecreatetruecolor($newWidth, $newHeight);
    if ($resized === false) {
        imagedestroy($source);
        return false;
    }

    $white = imagecolorallocate($resized, 255, 255, 255);
    imagefilledrectangle($resized, 0, 0, $newWidth, $newHeight, $white);
    imagealphablending($resized, true);
    if (!imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height)) {
        imagedestroy($source);
        imagedestroy($resized);
        return false;
    }
    imagedestroy($source);
    $written = @imagejpeg($resized, $destination, 85);
    imagedestroy($resized);
    return (bool) $written;
}

function deleteProfilePicture(string $filename): void
{

    if ($filename === '' || !preg_match('/^emp_\d+_[0-9a-f]{16}\.(?:jpg|jpeg|png|gif|webp)$/', $filename)) {
        return;
    }
    $path = PROFILE_PIC_DIR . '/' . $filename;
    if (is_file($path)) {
        unlink($path);
    }
}

function uploadErrorMessage(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE => 'The uploaded file exceeds the upload_max_filesize directive in php.ini.',
        UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the MAX_FILE_SIZE directive in the HTML form.',
        UPLOAD_ERR_PARTIAL => 'The uploaded file was only partially uploaded.',
        UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
        UPLOAD_ERR_NO_TMP_DIR => 'Missing a temporary folder on the server.',
        UPLOAD_ERR_CANT_WRITE => 'Failed to write the uploaded file to disk.',
        UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the file upload.',
        default => 'An unknown upload error occurred (code ' . $code . ').',
    };
}

$uploadsBase = __DIR__ . '/uploads';
if (!is_dir($uploadsBase) && !mkdir($uploadsBase, 0755, true) && !is_dir($uploadsBase)) {
    error_log('[profile_picture] could not create ' . $uploadsBase);
}

if (($_POST['action'] ?? '') === 'remove') {
    deleteProfilePicture($oldPicture);
    $stmt = $pdo->prepare('UPDATE employees SET profile_picture = NULL, updated_at = NOW() WHERE id = ?');
    $stmt->execute([$employeeId]);
    if (function_exists('logActivity')) { logActivity($pdo, 'remove_profile_picture', 'Removed profile picture'); }
    if ($isAjax) {
        picJsonResponse(true, 'Profile picture removed.');
    }
    picFlash('ok', 'Profile picture removed.', $return);
}

if (($_POST['action'] ?? '') === 'temp_upload') {
    $upload = $_FILES['profile_picture'] ?? null;
    if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        if ($isAjax) picJsonResponse(false, 'Please choose a photo to upload.');
        picFlash('err', 'Please choose a photo to upload.', $return);
    }
    if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
        if ($isAjax) picJsonResponse(false, uploadErrorMessage((int) $upload['error']));
        picFlash('err', uploadErrorMessage((int) $upload['error']), $return);
    }
    if ($upload['size'] > PROFILE_PIC_MAX_BYTES) {
        if ($isAjax) picJsonResponse(false, 'The photo is too large. Maximum size is 2 MB.');
        picFlash('err', 'The photo is too large. Maximum size is 2 MB.', $return);
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($upload['tmp_name']);
    if (!isset(PROFILE_PIC_ALLOWED_MIMES[$mime])) {
        if ($isAjax) picJsonResponse(false, 'Only photos are allowed (JPG, PNG, GIF, WebP or HEIC).');
        picFlash('err', 'Only photos are allowed (JPG, PNG, GIF, WebP or HEIC).', $return);
    }

    if (!is_dir(PROFILE_PIC_DIR) && !mkdir(PROFILE_PIC_DIR, 0755, true) && !is_dir(PROFILE_PIC_DIR)) {
        error_log('[profile_picture] could not create ' . PROFILE_PIC_DIR);
        if ($isAjax) picJsonResponse(false, 'The server could not store the photo (directory issue).');
        picFlash('err', 'The server could not store the photo (directory issue).', $return);
    }

    $tempDir = PROFILE_PIC_DIR . '/temp';
    if (!is_dir($tempDir) && !mkdir($tempDir, 0755, true) && !is_dir($tempDir)) {
        error_log('[profile_picture] could not create temp dir: ' . $tempDir);
        if ($isAjax) picJsonResponse(false, 'The server could not store the photo.');
        picFlash('err', 'The server could not store the photo.', $return);
    }

    $extension = PROFILE_PIC_MIME_TO_EXT[$mime] ?? 'jpg';
    $tempFilename = 'temp_' . $employeeId . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
    $tempPath = $tempDir . '/' . $tempFilename;

    if (!saveProfilePicture($upload['tmp_name'], $mime, $tempPath)) {
        if ($isAjax) picJsonResponse(false, 'The photo could not be processed.');
        picFlash('err', 'The photo could not be processed.', $return);
    }

    $tempUrl = 'uploads/profile_pictures/temp/' . $tempFilename;
    if ($isAjax) {
        picJsonResponse(true, 'Photo uploaded for preview.', $tempUrl);
    }

    $sep = strpos($return, '?') === false ? '?' : '&';
    $returnWithTemp = $return . $sep . 'temp_pic=' . $tempFilename;
    picFlash('ok', 'Photo ready for preview. Save the form to confirm.', $returnWithTemp);
}

$upload = $_FILES['profile_picture'] ?? null;
if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    if ($isAjax) picJsonResponse(false, 'Please choose a photo to upload.');
    picFlash('err', 'Please choose a photo to upload.', $return);
}
if ($upload['error'] !== UPLOAD_ERR_OK) {
    if ($isAjax) picJsonResponse(false, uploadErrorMessage((int) $upload['error']));
    picFlash('err', uploadErrorMessage((int) $upload['error']), $return);
}
if (!is_uploaded_file($upload['tmp_name'])) {
    if ($isAjax) picJsonResponse(false, 'Invalid upload request.');
    picFlash('err', 'Invalid upload request.', $return);
}
if ($upload['size'] > PROFILE_PIC_MAX_BYTES) {
    if ($isAjax) picJsonResponse(false, 'The photo is too large. Maximum size is 2 MB.');
    picFlash('err', 'The photo is too large. Maximum size is 2 MB.', $return);
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($upload['tmp_name']);
if (!isset(PROFILE_PIC_ALLOWED_MIMES[$mime])) {
    if ($isAjax) picJsonResponse(false, 'Only photos are allowed (JPG, PNG, GIF, WebP or HEIC).');
    picFlash('err', 'Only photos are allowed (JPG, PNG, GIF, WebP or HEIC).', $return);
}

if (!is_dir(PROFILE_PIC_DIR) && !mkdir(PROFILE_PIC_DIR, 0755, true) && !is_dir(PROFILE_PIC_DIR)) {
    error_log('[profile_picture] could not create ' . PROFILE_PIC_DIR);
    if ($isAjax) picJsonResponse(false, 'The server could not store the photo (directory issue). Please try again.');
    picFlash('err', 'The server could not store the photo (directory issue). Please try again.', $return);
}

if (!is_writable(PROFILE_PIC_DIR)) {
    error_log('[profile_picture] directory not writable: ' . PROFILE_PIC_DIR);
    if ($isAjax) picJsonResponse(false, 'The server could not store the photo (permission issue). Please try again.');
    picFlash('err', 'The server could not store the photo (permission issue). Please try again.', $return);
}

$extension = PROFILE_PIC_MIME_TO_EXT[$mime] ?? 'jpg';
$filename = 'emp_' . $employeeId . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
$destination = PROFILE_PIC_DIR . '/' . $filename;
error_log('[profile_picture] Attempting to save: ' . $destination . ' (mime: ' . $mime . ', size: ' . $upload['size'] . ')');
if (!saveProfilePicture($upload['tmp_name'], $mime, $destination)) {
    error_log('[profile_picture] saveProfilePicture failed for: ' . $destination);
    if ($isAjax) picJsonResponse(false, 'The photo could not be processed. Please try a different photo, or open it in Photos/Paint and save it as a JPG first.');
    picFlash('err', 'The photo could not be processed. Please try a different photo, or open it in Photos/Paint and save it as a JPG first.', $return);
}

$stmt = $pdo->prepare('UPDATE employees SET profile_picture = ?, updated_at = NOW() WHERE id = ?');
$stmt->execute([$filename, $employeeId]);
deleteProfilePicture($oldPicture);
if (function_exists('logActivity')) { logActivity($pdo, 'upload_profile_picture', 'Uploaded profile picture (' . ($upload['name'] ?? 'image') . ')'); }

$imageUrl = 'uploads/profile_pictures/' . $filename;

if (isset($isAjax) && $isAjax) {
    picJsonResponse(true, 'Profile picture updated.', $imageUrl);
}

$sep = strpos($return, '?') === false ? '?' : '&';
$returnWithCacheBust = $return . $sep . 'pic_updated=' . time();
picFlash('ok', 'Profile picture updated.', $returnWithCacheBust);
} catch (Throwable $e) {
    error_log('[profile_picture] uncaught error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (isset($isAjax) && $isAjax) {
        picJsonResponse(false, 'Server error: ' . $e->getMessage());
    }
    picFlash('err', 'Server error: ' . $e->getMessage(), $return ?? 'ems_view.php');
}
