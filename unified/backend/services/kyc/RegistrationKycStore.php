<?php
declare(strict_types=1);

/** Attempt-store contract. RegistrationKycPdoStore supplies additive, encrypted
 * DEVELOPMENT persistence with an explicit verified database boundary. No default
 * production adapter or connection is configured.
 * transaction() MUST lock an intake across begin/find/insert and atomically save
 * revisions plus audit events. replace() MUST compare-and-swap version or throw.
 * Pure tests also use synthetic memory. Neither adapter enables registration or
 * account activation by itself.
 */
interface RegistrationKycStore
{
    public function transaction(callable $work): mixed;
    public function findForIntake(string $intakeId): ?array;
    public function find(string $attemptId): ?array;
    public function insert(array $attempt): void;
    public function replace(array $attempt, int $expectedVersion): void;
}
