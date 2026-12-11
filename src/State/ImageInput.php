<?php

declare(strict_types=1);

namespace TasteLab\Decisions\State;

use TasteLab\Decisions\Exceptions\DecisionValidationException;

final class ImageInput
{
    public const array ALLOWED_DETAILS = ['auto', 'low', 'high'];

    private function __construct(
        public readonly string $url,
        public readonly ?string $detail = null,
    ) {
        if ($detail !== null && ! in_array($detail, self::ALLOWED_DETAILS, true)) {
            throw new DecisionValidationException(
                "Invalid image detail [{$detail}]. Allowed values: auto, low, high."
            );
        }
    }

    public static function from(string $urlOrDataUrl, ?string $detail = null): self
    {
        if (str_starts_with($urlOrDataUrl, 'data:')) {
            return self::fromDataUrl($urlOrDataUrl, $detail);
        }

        return self::fromUrl($urlOrDataUrl, $detail);
    }

    public static function fromUrl(string $url, ?string $detail = null): self
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new DecisionValidationException("Invalid image URL [{$url}].");
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new DecisionValidationException("Image URL must use http or https scheme [{$url}].");
        }

        return new self($url, $detail);
    }

    public static function fromDataUrl(string $dataUrl, ?string $detail = null): self
    {
        if (! preg_match('#^data:image/(png|jpeg|jpg|webp|gif);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $matches)) {
            throw new DecisionValidationException(
                'Image data URL must match data:image/(png|jpeg|jpg|webp|gif);base64,<data>.'
            );
        }

        if (base64_decode($matches[2], true) === false) {
            throw new DecisionValidationException('Image data URL contains invalid base64 content.');
        }

        return new self($dataUrl, $detail);
    }

    public static function fromBase64(string $base64, string $mimeType = 'image/png', ?string $detail = null): self
    {
        $normalized = preg_replace('/\s+/', '', $base64) ?? '';

        if ($normalized === '' || base64_decode($normalized, true) === false) {
            throw new DecisionValidationException('Image base64 string is invalid or empty.');
        }

        return self::fromDataUrl("data:{$mimeType};base64,{$normalized}", $detail);
    }

    public static function fromPath(string $path, ?string $mimeType = null, ?string $detail = null): self
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new DecisionValidationException("Image file does not exist or is not readable: [{$path}].");
        }

        $contents = file_get_contents($path);

        if ($contents === false || $contents === '') {
            throw new DecisionValidationException("Image file is empty or could not be read: [{$path}].");
        }

        $detectedMime = $mimeType ?? self::detectMimeType($path, $contents);

        return self::fromBase64(base64_encode($contents), $detectedMime, $detail);
    }

    public function isDataUrl(): bool
    {
        return str_starts_with($this->url, 'data:');
    }

    private static function detectMimeType(string $path, string $contents): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($extension) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => self::mimeFromBuffer($contents),
        };
    }

    private static function mimeFromBuffer(string $contents): string
    {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = finfo_buffer($finfo, $contents);
                if (is_string($mime) && str_starts_with($mime, 'image/')) {
                    return $mime;
                }
            }
        }

        throw new DecisionValidationException('Unable to determine image MIME type; pass $mimeType explicitly.');
    }
}
