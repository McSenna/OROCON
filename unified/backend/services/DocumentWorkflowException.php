<?php
declare(strict_types=1);
final class DocumentWorkflowException extends RuntimeException
{
    public function __construct(string $message,public readonly int $httpStatus=422,public readonly array $data=[])
    { parent::__construct($message); }
}
