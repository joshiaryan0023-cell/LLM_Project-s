<?php
declare(strict_types=1);

/** A problem the visitor can fix; the message is safe to show them. */
final class ValidationException extends RuntimeException {}

final class Validator
{
    /** MIME types we accept, decided from file CONTENT (finfo), never from the extension. */
    public const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp'];

    public static function name(string $raw): string
    {
        $n = trim((string) preg_replace('/\s+/u', ' ', $raw));
        $len = mb_strlen($n);
        if ($len < 1 || $len > 50) {
            throw new ValidationException('Please enter your name (1-50 characters).');
        }
        if (!preg_match('/^[\p{L}\p{M}\' .-]+$/u', $n)) {
            throw new ValidationException('Names may only contain letters, spaces, apostrophes, dots and hyphens.');
        }
        return $n;
    }

    public static function pin(string $pin): string
    {
        if (!preg_match('/^\d{4}$/', $pin)) {
            throw new ValidationException('Your PIN must be exactly 4 digits.');
        }
        return $pin;
    }

    public static function nameKey(string $name): string
    {
        return mb_strtolower($name, 'UTF-8');
    }

    /** Only the first name is ever shown on the public display. */
    public static function firstName(string $name): string
    {
        return explode(' ', trim($name))[0];
    }

    /**
     * Validate one entry of the normalised $_FILES array.
     * @param array{name:string,tmp_name:string,error:int,size:int} $f
     * @return array{mime:string,width:int,height:int}
     */
    public static function image(array $f, int $maxBytes, int $maxPixels, bool $trusted = false): array
    {
        $label = $f['name'] !== '' ? mb_substr(basename($f['name']), 0, 40) : 'file';
        switch ($f['error']) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                throw new ValidationException("$label is too large (max " . intdiv($maxBytes, 1048576) . ' MB).');
            case UPLOAD_ERR_NO_FILE:
                throw new ValidationException('No file was selected.');
            default:
                throw new ValidationException("$label could not be uploaded. Please try again.");
        }
        if (!$trusted && !is_uploaded_file($f['tmp_name'])) {
            throw new ValidationException("$label was not a valid upload.");
        }
        $size = filesize($f['tmp_name']);
        if ($size === false || $size === 0) {
            throw new ValidationException("$label is empty.");
        }
        if ($size > $maxBytes) {
            throw new ValidationException("$label is too large (max " . intdiv($maxBytes, 1048576) . ' MB).');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if (!in_array($mime, self::ALLOWED_MIME, true)) {
            throw new ValidationException("$label is not a JPG, PNG or WebP image.");
        }
        $info = @getimagesize($f['tmp_name']);
        if ($info === false) {
            throw new ValidationException("$label is not a readable image.");
        }
        [$w, $h] = $info;
        if ($w < 1 || $h < 1 || $w * $h > $maxPixels) {
            throw new ValidationException("$label has too many pixels (max " . round($maxPixels / 1e6) . ' megapixels).');
        }
        return ['mime' => $mime, 'width' => $w, 'height' => $h];
    }

    /** Turn PHP's awkward $_FILES['photos'] layout into a list of single-file arrays. */
    public static function normaliseFiles(array $files): array
    {
        if (!isset($files['name'])) {
            return [];
        }
        if (!is_array($files['name'])) {
            return [$files];
        }
        $out = [];
        foreach (array_keys($files['name']) as $i) {
            $out[] = [
                'name' => (string) $files['name'][$i], 'tmp_name' => (string) $files['tmp_name'][$i],
                'error' => (int) $files['error'][$i], 'size' => (int) $files['size'][$i],
            ];
        }
        // Ignore empty slots that browsers send when nothing was chosen
        return array_values(array_filter($out, fn($f) => $f['error'] !== UPLOAD_ERR_NO_FILE));
    }
}
