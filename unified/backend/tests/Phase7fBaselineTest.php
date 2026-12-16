<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
require_once __DIR__.'/../synthetic/apache/Phase7fPlan.php';
$r=['verification'=>'PASS','queries'=>'SELECT_only','run'=>'e6d09a8901f0ad7f86a7301fad36e4ce','owned_roots_absent'=>true,'deleted_row_count'=>11,
 'all_original_rows_unchanged'=>true,'all_original_file_hashes_unchanged'=>true,'original_file_count'=>376,'lease_archived_verified'=>true,'active_lease_absent'=>true,
 'after_row_manifest_sha256'=>'13535a6fe21b6f04a9a7ed16bc4db79135b48a9fb05bf90509439683087c2771',
 'upload_manifest_sha256'=>'61299216d14f68d077ad4710c574d5461e416eadf421841ff1d85ae129c36d27',
 'journal_sha256'=>'db84420bfc9262605267f4ffa0cfe5ad29ef13a472bfd434d036f288a05c1fff',
 'http_evidence_sha256'=>'ffaf2848cb5da66ec61a10041f0d2561cfa54081542325c5910a331b3ccfd473',
 'lease_archive_sha256'=>'99f42b0aa54855b1572a143a3969dd9267315fc836f63511cd6b7dc736705d9a'];
$n=0;$ok=static function(bool $v)use(&$n):void{if(!$v)throw new RuntimeException('F baseline assertion');++$n;};
$deny=static function(array $v):bool{try{Phase7fPlan::assertPrevious($v);return false;}catch(RuntimeException $e){return true;}};
Phase7fPlan::assertPrevious($r);$ok(true);
foreach($r as $key=>$value){$bad=$r;unset($bad[$key]);$ok($deny($bad));$bad=$r;$bad[$key]=is_bool($value)?false:'forged';$ok($deny($bad));}
echo "$n database-free F baseline checks passed.\n";
