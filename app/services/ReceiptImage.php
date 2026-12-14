<?php

namespace App\Services;

final class ReceiptImage
{
    private const UPLOAD_SUBDIR = 'receipts';
    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Kiểm tra xem đường dẫn ảnh biên lai có hợp lệ và an toàn không
     */
    public static function validPath(?string $path): bool
    {
        return is_string($path) && preg_match('~\A(?:uploads/)?receipts/receipt_[1-9][0-9]*_[a-f0-9]{16}\.(jpg|png|webp)\z~', $path) === 1;
    }

    /**
     * Lưu file ảnh biên lai được tải lên từ form
     *
     * @param array|null $file Thông tin file từ $_FILES['bien_lai']
     * @param int $bookingId Mã đặt sân
     * @return string Mã đường dẫn tương đối trong storage riêng, chỉ đọc qua route có kiểm tra quyền.
     * @throws ValidationException
     */
    public static function store(?array $file, int $bookingId, ?string $storageRoot = null): string
    {
        if ($file === null || ($file['error'] ?? null) === UPLOAD_ERR_NO_FILE) {
            throw new ValidationException(['bien_lai' => 'Vui lòng chọn ảnh chụp màn hình biên lai chuyển khoản.']);
        }

        $tmp = $file['tmp_name'] ?? null;
        if (in_array($file['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new ValidationException(['bien_lai' => 'Ảnh vượt giới hạn tải lên của máy chủ hoặc biểu mẫu. Tối đa 5 MB.']);
        }
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)) {
            throw new ValidationException(['bien_lai' => 'File tải lên bị lỗi hoặc không hợp lệ.']);
        }

        if (filesize($tmp) > 5 * 1024 * 1024) {
            throw new ValidationException(['bien_lai' => 'Ảnh vượt dung lượng tối đa 5 MB.']);
        }
        if (!class_exists(\finfo::class) || !function_exists('imagecreatefromstring')) {
            error_log('Receipt upload requires PHP fileinfo and GD; sapi=' . PHP_SAPI);
            throw new ValidationException(['bien_lai' => 'Máy chủ chưa bật bộ kiểm tra ảnh fileinfo/GD. Vui lòng liên hệ cơ sở để được hỗ trợ.']);
        }
        $ext = UploadedImage::extension($tmp, 5 * 1024 * 1024, 12000, 16000000);
        if ($bookingId < 1 || $ext === null) {
            throw new ValidationException(['bien_lai' => 'Vui lòng chọn ảnh JPG, PNG hoặc WebP hợp lệ, tối đa 5 MB.']);
        }

        $storageRoot ??= dirname(__DIR__, 2) . '/storage';
        $targetDir = $storageRoot . '/' . self::UPLOAD_SUBDIR;
        clearstatcache(true, $targetDir);
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0700, true);
        }
        $targetDir = self::directory($storageRoot, self::UPLOAD_SUBDIR);

        $filename = sprintf('receipt_%d_%s.%s', $bookingId, bin2hex(random_bytes(8)), $ext);
        $relativePath = self::UPLOAD_SUBDIR . '/' . $filename;
        if ($targetDir === null || !UploadedImage::store($tmp, $targetDir . DIRECTORY_SEPARATOR . $filename)) {
            error_log($targetDir === null ? 'Receipt storage directory is unavailable.' : 'Receipt file could not be written.');
            throw new ValidationException(['bien_lai' => 'Không thể lưu file ảnh biên lai. Vui lòng thử lại.']);
        }
        @chmod($targetDir . DIRECTORY_SEPARATOR . $filename, 0600);

        return $relativePath;
    }

    /**
     * Trích xuất đường dẫn ảnh biên lai từ ghi chú thanh toán (nếu có)
     */
    public static function getReceiptFromNote(?string $note): ?string
    {
        if (!$note) {
            return null;
        }

        if (preg_match('~\[BIEN_LAI:([^\]]+)\]~', $note, $matches)) {
            $path = trim($matches[1]);
            return self::validPath($path) ? $path : null;
        }

        return null;
    }

    /**
     * Tìm đường dẫn ảnh biên lai cho đơn đặt sân:
     * Tương thích ảnh cũ được liên kết rõ ràng qua [BIEN_LAI:...].
     * Không quét đĩa hoặc coi file mồ côi là minh chứng.
     */
    public static function findForBooking(int $bookingId, ?string $note = null): ?string
    {
        $fromNote = self::getReceiptFromNote($note);
        if ($fromNote && self::file($fromNote, $bookingId) !== null) {
            return $fromNote;
        }

        return null;
    }

    /** Only explicitly linked files whose filename belongs to this booking are readable. */
    public static function file(string $path, int $bookingId, ?string $storageRoot = null): ?array
    {
        if (!self::validPath($path) || !str_starts_with(basename($path), 'receipt_' . $bookingId . '_')) return null;
        $name = basename($path);
        $storageRoot ??= dirname(__DIR__, 2) . '/storage';
        $absolute = self::existingFile(self::directory($storageRoot, self::UPLOAD_SUBDIR), $name);
        if ($absolute === null && str_starts_with($path, 'uploads/')) {
            $absolute = self::existingFile(self::directory(dirname(__DIR__, 2) . '/public', 'uploads/receipts'), $name);
        }
        if ($absolute === null) return null;
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($absolute);
        $size = @getimagesize($absolute);
        if (!isset(self::ALLOWED_MIMES[$mime]) || !$size || $size['mime'] !== $mime
            || pathinfo($absolute, PATHINFO_EXTENSION) !== self::ALLOWED_MIMES[$mime]) return null;
        return ['path' => $path, 'absolute' => $absolute, 'mime' => $mime];
    }

    public static function removeStored(string $path, ?string $storageRoot = null): void
    {
        if (!self::validPath($path) || !str_starts_with($path, self::UPLOAD_SUBDIR . '/')) return;
        $directory = self::directory($storageRoot ?? dirname(__DIR__, 2) . '/storage', self::UPLOAD_SUBDIR);
        $absolute = self::existingFile($directory, basename($path));
        if ($absolute !== null && !@unlink($absolute)) error_log('Could not remove a rolled-back receipt.');
    }

    private static function directory(string $root, string $subdirectory): ?string
    {
        $root = realpath($root);
        if ($root === false) return null;
        $root = str_replace('\\', '/', $root);
        $expected = $root . '/' . $subdirectory;
        clearstatcache(true, $expected);
        $resolved = realpath($expected);
        return $resolved !== false && is_dir($resolved) && str_replace('\\', '/', $resolved) === $expected ? $resolved : null;
    }

    private static function existingFile(?string $directory, string $name): ?string
    {
        if ($directory === null) return null;
        $path = $directory . DIRECTORY_SEPARATOR . $name;
        return !is_link($path) && is_file($path) && realpath($path) === $path ? $path : null;
    }

    /**
     * Lọc bỏ thẻ [BIEN_LAI:...] khỏi chuỗi ghi chú để hiển thị văn bản ghi chú sạch sẽ
     */
    public static function stripReceiptTag(?string $note): string
    {
        if (!$note) {
            return '';
        }
        return trim(preg_replace('~\[BIEN_LAI(?:_GUI_LUC)?:[^\]]+\]~', '', $note));
    }

    public static function sentAt(?string $note): ?string
    {
        if (!preg_match('~\[BIEN_LAI_GUI_LUC:([^\]]+)\]~', $note ?? '', $match)) return null;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $match[1]);
        return $date && $date->format('Y-m-d H:i:s') === $match[1] ? $match[1] : null;
    }

    /**
     * Gắn thẻ biên lai vào chuỗi ghi chú
     */
    public static function appendReceiptToNote(?string $existingNote, string $path, ?string $sentAt = null): string
    {
        $sentAt ??= self::sentAt($existingNote);
        $clean = self::stripReceiptTag($existingNote);
        $tag = "[BIEN_LAI:$path]";
        if ($sentAt !== null) $tag .= " [BIEN_LAI_GUI_LUC:$sentAt]";
        $note = $clean !== '' ? $clean . ' ' . $tag : $tag;
        if (mb_strlen($note, 'UTF-8') > 500) throw new ValidationException(['bien_lai' => 'Ghi chú thanh toán quá dài để lưu liên kết minh chứng an toàn. Vui lòng liên hệ cơ sở.']);
        return $note;
    }
}
