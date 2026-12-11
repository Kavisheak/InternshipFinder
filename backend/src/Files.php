<?php
declare(strict_types=1);

namespace App;

class Files
{
    private const TYPES = [
        'document' => ['pdf' => 'application/pdf', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'image' => ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'],
    ];

    /**
     * Store an uploaded file after validating extension, real MIME type and size.
     * Files live outside the web root's public paths and are only served through /api/files/{id}.
     */
    /** Upload a document or an image, whichever the file is. */
    public static function uploadAny(string $field, string $purpose): int
    {
        $ext = strtolower(pathinfo((string)($_FILES[$field]['name'] ?? ''), PATHINFO_EXTENSION));
        return self::upload($field, isset(self::TYPES['image'][$ext]) ? 'image' : 'document', $purpose);
    }

    public static function has(string $field): bool
    {
        return isset($_FILES[$field]) && $_FILES[$field]['error'] !== UPLOAD_ERR_NO_FILE;
    }

    public static function upload(string $field, string $kind, string $purpose): int
    {
        if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) fail('Please choose a file to upload.');
        $f = $_FILES[$field];
        if ($f['error'] !== UPLOAD_ERR_OK) fail('The upload failed. Please try again.');

        $allowed = self::TYPES[$kind];
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        $label = $kind === 'image' ? 'JPG, PNG or WEBP image' : 'PDF or DOCX document';
        if (!isset($allowed[$ext])) fail("Wrong file type. Please upload a $label.");

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($f['tmp_name']);
        $okMimes = array_values($allowed);
        if ($ext === 'docx') $okMimes[] = 'application/zip';
        if (!in_array($mime, $okMimes, true)) fail("The file content does not look like a $label.");

        $maxMb = $kind === 'image' ? Settings::int('max_image_mb') : Settings::int('max_cv_mb');
        if ($f['size'] > $maxMb * 1024 * 1024) fail("File is too large. The limit is {$maxMb} MB.");

        $dir = STORAGE_DIR . '/uploads/' . gmdate('Y/m');
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        $stored = gmdate('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], STORAGE_DIR . '/uploads/' . $stored)) fail('Could not save the file.', 500);

        return Db::insert('files', [
            'owner_user_id' => Auth::id(),
            'purpose' => $purpose,
            'original_name' => mb_substr(basename((string)$f['name']), 0, 200),
            'stored_name' => $stored,
            'mime' => $allowed[$ext],
            'size' => (int)$f['size'],
            'created_at' => now(),
        ]);
    }

    /** Can the current user read this file? Owner, admin, or a company the student applied to. */
    public static function canRead(array $file, array $user): bool
    {
        if ($user['role'] === 'admin') return true;
        if ((int)$file['owner_user_id'] === $user['id']) return true;
        if (Workspace::canReadFile((int)$file['id'], $user)) return true;
        if ($user['role'] === 'company' && !empty($user['company_id'])) {
            // Student documents attached to an application to this company
            return (bool)Db::value(
                "SELECT 1 FROM applications a JOIN postings p ON p.id = a.posting_id
                 LEFT JOIN student_profiles sp ON sp.user_id = a.student_id
                 WHERE p.company_id = ? AND (a.cv_file_id = ? OR sp.photo_file_id = ? OR sp.cv_file_id = ?) LIMIT 1",
                [$user['company_id'], $file['id'], $file['id'], $file['id']]
            );
        }
        if ($user['role'] === 'student') {
            // Company logos are public to students
            return (bool)Db::value("SELECT 1 FROM companies WHERE logo_file_id = ?", [$file['id']]);
        }
        return false;
    }

    public static function serve(int $id): void
    {
        $file = Db::one("SELECT * FROM files WHERE id = ?", [$id]);
        $user = Auth::user();
        if (!$file) fail('File not found.', 404);
        $isLogo = (bool)Db::value("SELECT 1 FROM companies WHERE logo_file_id = ?", [$id]);
        if (!$isLogo) {
            if (!$user) fail('Please sign in to continue.', 401);
            if (!self::canRead($file, $user)) {
                Audit::log('access_denied', 'file', $id);
                fail('You do not have access to this file.', 403);
            }
        }
        $path = STORAGE_DIR . '/uploads/' . $file['stored_name'];
        if (!is_file($path)) fail('File not found.', 404);
        $inline = str_starts_with($file['mime'], 'image/') || $file['mime'] === 'application/pdf';
        header('Content-Type: ' . $file['mime']);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^\w .()-]+/u', '_', $file['original_name']) . '"');
        header('Cache-Control: private, max-age=300');
        readfile($path);
    }
}
