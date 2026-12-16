<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('Forbidden.');}
$sql=file_get_contents(__DIR__.'/../staging/schema.sql');
if(!is_string($sql))throw new RuntimeException('Staging schema unavailable');
$checks=0;$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;};
$check(str_contains($sql,'USE `oroconnect_acceptance_local`;'),'pins explicit staging database');
$check(!preg_match('/oroconnect_(?:db|restore_test|func_test|e2e_test)/i',$sql),'contains no protected database identifier');
$check(!preg_match('/\b(?:DROP\s+(?:DATABASE|TABLE)|TRUNCATE\s+TABLE|DELETE\s+FROM)\b/i',$sql),'contains no destructive import statement');
$check(!preg_match('/^\s*INSERT\s+INTO\s+`?(?:users|residents|barangay_officials)`?/im',$sql),'contains no resident, admin, or official seed rows');
$check(!preg_match('/^\s*INSERT\s+INTO\b/im',$sql),'contains no seed data of any kind');
$check(!str_contains($sql,'admin@oroconnect.local'),'contains no embedded default administrator account');
$check((bool)preg_match('/`appointment_date`\s+DATE\s+NOT NULL/i',$sql),'uses current appointment DATE field');
$check((bool)preg_match('/`start_time`\s+TIME\s+NOT NULL/i',$sql),'uses current appointment TIME field');
$check((bool)preg_match('/`end_time`\s+TIME\s+NOT NULL/i',$sql),'uses current appointment end TIME field');
$check((bool)preg_match("/ENUM\\('pending', 'approved', 'completed', 'cancelled', 'rejected'\\)/i",$sql),'uses compatible appointment statuses');
foreach(['users','document_types','document_requests','appointments','password_reset_otps','password_recovery_audit'] as $table)$check((bool)preg_match('/CREATE TABLE IF NOT EXISTS `'.preg_quote($table,'/').'`/i',$sql),'contains '.$table.' schema');
echo 'PASS: '.$checks.' staging schema safety checks'.PHP_EOL;
