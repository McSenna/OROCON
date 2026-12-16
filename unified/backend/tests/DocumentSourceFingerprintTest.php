<?php
declare(strict_types=1);
require_once __DIR__.'/../../tools/official-release-config/DocumentSourceFingerprint.php';
$checks=0;$check=static function(bool $v)use(&$checks):void{++$checks;if(!$v)throw new RuntimeException('DOCUMENT_FINGERPRINT_TEST_FAILED');};
$a='<?php class Example { public static function fee(): int { return 10; } private function guard(): bool { return $this->actor() === "admin"; } }';
$b=str_replace('return 10;','/* different formatting and comment */ return   10 ;',$a);
$x=DocumentSourceFingerprint::inspect($a);$y=DocumentSourceFingerprint::inspect($b);
$check($x['source_sha256']!==$y['source_sha256']);$check($x['normalized_tokens_sha256']===$y['normalized_tokens_sha256']);
$check($x['named_function_sha256']===$y['named_function_sha256']);
$changed=DocumentSourceFingerprint::inspect(str_replace('return 10;','return 0;',$a));
$check($x['named_function_sha256']['fee']!==$changed['named_function_sha256']['fee']);
$check($x['named_function_sha256']['guard']===$changed['named_function_sha256']['guard']);
$guard=DocumentSourceFingerprint::inspect(str_replace('$this->actor() === "admin"','true',$a));
$check($x['named_function_sha256']['guard']!==$guard['named_function_sha256']['guard']);
$interpolation='<?php class Sample { function render($r) { $f = function () { return "{$r[\'name\']}"; }; return $f(); } function next() { return 1; } }';
$check(array_keys(DocumentSourceFingerprint::inspect($interpolation)['named_function_sha256'])===['next','render']);
$check($x['source_executed']===false&&$x['literal_values_printed']===false);
echo json_encode(['status'=>'PASS','checks'=>$checks,'source_execution'=>false,'database_connections'=>0,'network_requests'=>0]),PHP_EOL;
