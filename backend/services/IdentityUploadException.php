<?php
declare(strict_types=1);
final class IdentityUploadException extends RuntimeException {
    public function __construct(string $message,public readonly int $httpStatus=422,public readonly bool $cleanupSafe=true) { parent::__construct($message); }
}
