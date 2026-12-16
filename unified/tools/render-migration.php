<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../backend/migrations/UnifiedDocumentSchema.php';
$body="-- REVIEW PLAN ONLY. No data changes, seed fees or automatic execution.\n-- MariaDB verification, backups, cutover, privileges and separate release approval required.\n\n";
foreach(UnifiedDocumentSchema::statements('mysql')as $sql)$body.=$sql.";\n\n";
$file=__DIR__.'/../backend/migrations/20261202_unified_documents.sql';
if(is_file($file)&&file_get_contents($file)!==$body)throw new RuntimeException('Migration artifact changed; review before replacing.');
if(!is_file($file))file_put_contents($file,$body,LOCK_EX);
echo json_encode(['status'=>'PLAN_RENDERED_NOT_EXECUTED','sha256'=>hash('sha256',$body),'statements'=>count(UnifiedDocumentSchema::statements('mysql'))]),PHP_EOL;
