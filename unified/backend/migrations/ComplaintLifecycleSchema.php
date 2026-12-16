<?php
declare(strict_types=1);
/** Prepared migration only. Never run implicitly from a request. Old rows untouched. */
final class ComplaintLifecycleSchema
{
    public static function statements(string $driver):array
    {
        if($driver==='mysql')return ["ALTER TABLE complaints ADD COLUMN subject VARCHAR(180) NULL, ADD COLUMN resolution TEXT NULL, ADD COLUMN closure_reason VARCHAR(32) NULL, MODIFY COLUMN status ENUM('received','under_review','in_progress','resolved','closed','pending','rejected') NOT NULL DEFAULT 'received'"];
        if($driver==='sqlite')return ['ALTER TABLE complaints ADD COLUMN subject TEXT NULL','ALTER TABLE complaints ADD COLUMN resolution TEXT NULL','ALTER TABLE complaints ADD COLUMN closure_reason TEXT NULL'];
        throw new InvalidArgumentException('Unsupported migration driver.');
    }
}
