<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(78);
require_once dirname(__DIR__,2).'/backend/migrations/DocumentPdfSchema.php';
$out="-- OroConnect additive retained-document PDF migration.\n-- No demonstration users, fees, approvals, payments or policies are inserted.\n-- Requires the existing document_requests/users tables with INT UNSIGNED IDs.\n-- MariaDB DDL commits independently; back up first. Re-running preserves records.\n\n";
foreach(DocumentPdfSchema::statements('mysql')as $sql)$out.=preg_replace('/^CREATE TABLE /','CREATE TABLE IF NOT EXISTS ',$sql).";\n\n";
file_put_contents(dirname(__DIR__,2).'/backend/migrations/20261213_document_pdf_review.sql',$out);
echo "Additive migration generated: 3 PDF tables; no seed records.\n";
