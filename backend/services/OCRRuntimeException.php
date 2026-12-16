<?php
declare(strict_types=1);

/** Fixed diagnostic categories only; never attach process output or file paths. */
final class OCRRuntimeException extends RuntimeException
{
    public function __construct(public readonly string $category)
    {
        if (!in_array($category, ['binary_unavailable','image_unavailable','process_unavailable','process_failed','timeout','output_limit'], true)) {
            throw new InvalidArgumentException('Unknown OCR runtime category.');
        }
        parent::__construct('OCR runtime unavailable.');
    }
}
