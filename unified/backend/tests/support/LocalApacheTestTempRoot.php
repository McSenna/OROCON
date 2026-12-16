<?php
declare(strict_types=1);

/** Test-only selector: every candidate must pass the production storage guard. */
final class LocalApacheTestTempRoot
{
    /** @param list<string> $candidates */
    public static function resolve(array $candidates, callable $assertPrivate): string
    {
        foreach ($candidates as $candidate) {
            if ($candidate === '') { continue; }
            try {
                $assertPrivate($candidate);
                return $candidate;
            } catch (RuntimeException) {
                // A test fixture may not use a temp root whose ancestors fail
                // the production canonical-path/private-storage checks.
            }
        }

        throw new RuntimeException('No canonical private test temp root is available');
    }
}
