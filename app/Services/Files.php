<?php
declare(strict_types=1);
namespace Nexora\Services;

use Nexora\Http\Problem;
use Nexora\Repositories\Tenant;

final class Files
{
    public function __construct(private readonly Tenant $tenant) {}

    public static function provided(array $file): bool { return ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE; }

    public function store(array $file, string $purpose, bool $imageOnly = false): int
    {
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')
            || ($file['size'] ?? 0) < 1 || $file['size'] > 8 * 1024 * 1024) {
            throw new Problem('Choose a valid file up to 8 MB.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $allowed = $imageOnly ? ['image/png', 'image/jpeg'] : ['image/png', 'image/jpeg', 'application/pdf'];
        if (!in_array($mime, $allowed, true)) {
            throw new Problem($imageOnly ? 'Choose a PNG or JPEG image.' : 'Choose a PDF, PNG or JPEG file.');
        }
        if (str_starts_with($mime, 'image/')) {
            $dimensions = @getimagesize($file['tmp_name']);
            if (!$dimensions || $dimensions[0] * $dimensions[1] > 12000000) {
                throw new Problem('Choose a valid image with at most 12 megapixels.');
            }
        }
        return $this->save(file_get_contents($file['tmp_name']), (string) $file['name'], $mime, $purpose);
    }

    public function save(string $data, string $name, string $mime, string $purpose): int
    {
        $key = bin2hex(random_bytes(20));
        $dir = BASE_PATH . '/storage/uploads';
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $target = "$dir/$key";
        if (file_put_contents($target, $data, LOCK_EX) !== strlen($data)) {
            @unlink($target);
            throw new Problem('The file could not be stored.', 500);
        }
        @chmod($target, 0600);
        try {
            $id = $this->tenant->insert('files', [
                'disk_key' => $key, 'filename' => mb_substr(str_replace(["\r","\n","\0"], '', basename(str_replace('\\', '/', $name))), 0, 250),
                'mime' => $mime, 'bytes' => strlen($data), 'sha256' => hash('sha256', $data), 'purpose' => $purpose,
            ]);
            $this->tenant->db->afterRollback(static fn () => @unlink($target));
            return $id;
        } catch (\Throwable $ex) {
            @unlink($target);
            throw $ex;
        }
    }

    public function verified(array $row): string
    {
        if (!preg_match('/^[0-9a-f]{40}$/', $row['disk_key'])) {
            throw new Problem('The stored file is unavailable.', 404);
        }
        $path = BASE_PATH . '/storage/uploads/' . $row['disk_key'];
        if (!is_file($path) || !hash_equals($row['sha256'], hash_file('sha256', $path))) {
            throw new Problem('The stored file is unavailable or did not pass verification.', 404);
        }
        return $path;
    }

    public function download(int $id, string $purpose, bool $inline = false): never
    {
        $row = $this->tenant->find('files', $id);
        if ($row['purpose'] !== $purpose) {
            throw new Problem('File unavailable.', 404);
        }
        $path = $this->verified($row);
        header('Content-Type: ' . $row['mime']);
        header('Content-Length: ' . $row['bytes']);
        header("Content-Disposition: " . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($row['filename']));
        readfile($path);
        exit;
    }

    public function image(?int $id, string $purpose): string
    {
        if (!$id) {
            return '';
        }
        $row = $this->tenant->find('files', $id);
        if ($row['purpose'] !== $purpose || !in_array($row['mime'], ['image/png', 'image/jpeg'], true)) {
            return '';
        }
        return 'data:' . $row['mime'] . ';base64,' . base64_encode(file_get_contents($this->verified($row)));
    }
}
