<?php

declare(strict_types=1);

namespace TasteLab\Decisions\State;

use TasteLab\Decisions\Exceptions\DecisionValidationException;

final class ImageAsset
{
    public const array ALLOWED_FORMATS = ['png', 'jpg', 'jpeg'];

    public function __construct(
        public readonly string $format,
        public readonly string $dataBase64,
    ) {
        $normalizedFormat = strtolower($format);

        if (! in_array($normalizedFormat, self::ALLOWED_FORMATS, true)) {
            throw new DecisionValidationException(
                "Invalid asset image format [{$format}]. Allowed: png, jpg, jpeg."
            );
        }

        if ($dataBase64 === '' || base64_decode($dataBase64, true) === false) {
            throw new DecisionValidationException('Asset data_base64 must be valid non-empty base64.');
        }
    }

    public static function fromPath(string $path): self
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new DecisionValidationException("Asset image file does not exist or is not readable: [{$path}].");
        }

        $contents = file_get_contents($path);

        if ($contents === false || $contents === '') {
            throw new DecisionValidationException("Asset image file is empty: [{$path}].");
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $format = match ($ext) {
            'png' => 'png',
            'jpg' => 'jpg',
            'jpeg' => 'jpeg',
            default => throw new DecisionValidationException(
                "Asset image file [{$path}] must be png, jpg, or jpeg."
            ),
        };

        return new self($format, base64_encode($contents));
    }

    public static function fromDataUrl(string $dataUrl): self
    {
        if (! preg_match('#^data:image/(png|jpeg|jpg);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $matches)) {
            throw new DecisionValidationException(
                'Asset data URL must match data:image/(png|jpeg|jpg);base64,<data>.'
            );
        }

        $format = $matches[1] === 'jpeg' ? 'jpeg' : $matches[1];

        return new self($format, $matches[2]);
    }
}
