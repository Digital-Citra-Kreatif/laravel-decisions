<?php

declare(strict_types=1);

namespace TasteLab\Decisions\Answers;

use ArrayAccess;
use Illuminate\Contracts\Support\Arrayable;
use LogicException;

/**
 * @implements ArrayAccess<string, float>
 * @implements Arrayable<string, float>
 */
final class BoxEdges implements Arrayable, ArrayAccess
{
    public function __construct(
        public readonly float $top,
        public readonly float $bottom,
        public readonly float $left,
        public readonly float $right,
    ) {}

    public function width(): float
    {
        return max(0.0, $this->right - $this->left);
    }

    public function height(): float
    {
        return max(0.0, $this->bottom - $this->top);
    }

    public function pad(float $padding): self
    {
        return new self(
            top: max(0.0, $this->top - $padding),
            bottom: min(1.0, $this->bottom + $padding),
            left: max(0.0, $this->left - $padding),
            right: min(1.0, $this->right + $padding),
        );
    }

    /**
     * @return array{left: int, top: int, right: int, bottom: int}
     */
    public function toPixels(int $imageWidth, int $imageHeight): array
    {
        return [
            'left' => (int) round($this->left * $imageWidth),
            'top' => (int) round($this->top * $imageHeight),
            'right' => (int) round($this->right * $imageWidth),
            'bottom' => (int) round($this->bottom * $imageHeight),
        ];
    }

    /**
     * @return array{top: float, bottom: float, left: float, right: float}
     */
    public function toArray(): array
    {
        return [
            'top' => $this->top,
            'bottom' => $this->bottom,
            'left' => $this->left,
            'right' => $this->right,
        ];
    }

    public function offsetExists(mixed $offset): bool
    {
        return in_array($offset, ['top', 'bottom', 'left', 'right'], true);
    }

    public function offsetGet(mixed $offset): float
    {
        return match ($offset) {
            'top' => $this->top,
            'bottom' => $this->bottom,
            'left' => $this->left,
            'right' => $this->right,
            default => throw new LogicException("Invalid box edge key [{$offset}]."),
        };
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException('BoxEdges is immutable.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException('BoxEdges is immutable.');
    }
}
