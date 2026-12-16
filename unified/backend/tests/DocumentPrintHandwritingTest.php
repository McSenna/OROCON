<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(78);
require_once __DIR__.'/../services/TemplatePreviewService.php';
require_once __DIR__.'/../services/DocumentPrintPolicy.php';
$out = realpath($argv[1] ?? '');
if (!$out || basename($out)!=='admin-workflow-audit-20261127-r1') throw new RuntimeException('Audit destination refused.');
$out .= '/pdf-run-'.bin2hex(random_bytes(5));
mkdir($out,0700);
$root = dirname(__DIR__);
$sandbox = $out.'/sandbox';
if (file_exists($sandbox)) throw new RuntimeException('Preserve existing test evidence; do not overwrite.');
mkdir($sandbox,0700);
$copy = ['controllers/DocumentController.php','services/TemplatePreviewService.php','services/DocumentPrintPolicy.php',
    'templates/barangay-clearance.pdf','templates/barangay-clearance.jpg','templates/certification.pdf','templates/certificate-of-indigency.pdf',
    'vendor/tecnickcom/tcpdf/fonts/helvetica.php'];
foreach ($copy as $name) {
    if (!is_dir(dirname($sandbox.'/'.$name))) mkdir(dirname($sandbox.'/'.$name),0700,true);
    copy($root.'/'.$name,$sandbox.'/'.$name);
    if (hash_file('sha256',$root.'/'.$name)!==hash_file('sha256',$sandbox.'/'.$name)) throw new RuntimeException('Source copy mismatch.');
}
foreach (['helpers/exception.php','helpers/verification.php','services/MailService.php','services/ResidentNotificationService.php',
    'services/DocumentQueueService.php','services/DocumentRequestCatalog.php','services/DocumentWorkflowService.php'] as $name) {
    if (!is_dir(dirname($sandbox.'/'.$name))) mkdir(dirname($sandbox.'/'.$name),0700,true);
    file_put_contents($sandbox.'/'.$name,'<?php // Inert dependency: PDF read handlers must not use it.');
}
mkdir($sandbox.'/config',0700,true);
file_put_contents($sandbox.'/config/database.php','<?php function getDatabase(): PDO { return $GLOBALS["db"]; }');
file_put_contents($sandbox.'/helpers/response.php','<?php function jsonResponse($ok,$message,$data=[],$status=200): void { http_response_code($status); echo json_encode(["success"=>$ok,"message"=>$message,"data"=>$data]); exit; }');
file_put_contents($sandbox.'/helpers/admin.php','<?php function oroconnect_require_admin(): array { ++$GLOBALS["admin_checks"]; $role=$GLOBALS["fixture"]["actor"]??"admin"; if($role!=="admin") jsonResponse(false,"Denied",[],$role==="guest"?401:403); return ["id"=>101]; }');
mkdir($out.'/pdfs',0700);
mkdir($out.'/fixtures',0700);
$checks = 0;
$check = static function(bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
};
$resident = ['first_name'=>'SYNTHETIC','middle_name'=>'MARIA','last_name'=>'PEÑA SAMPLE','suffix'=>null,
    'address'=>'SYNTHETIC SAMPLE STREET','house_no'=>'12','birthdate'=>'1990-04-12','place_of_birth'=>'SYNTHETIC SAMPLE',
    'gender'=>'Female','civil_status'=>'Single','height'=>'160 cm','weight'=>'55','weight_unit'=>'kg','educational_attainment'=>'College','purok'=>'5'];
$incomplete = array_fill_keys(array_keys($resident),null);
foreach (['first_name','middle_name','last_name','suffix'] as $key) $incomplete[$key]=$resident[$key];
$run = static function(array $fixture,string $case) use ($out,$sandbox): array {
    $input=$out.'/fixtures/'.$case.'.json'; file_put_contents($input,json_encode($fixture,JSON_UNESCAPED_UNICODE));
    $cmd=[PHP_BINARY,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring','-d','extension=pdo_sqlite',
        '-d','display_errors=0','-d','log_errors=0','-d','zend.exception_ignore_args=1',__DIR__.'/support/DocumentPrintAuditWorker.php',$sandbox,$input];
    $p=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($p)) throw new RuntimeException('Worker unavailable.');
    fclose($pipes[0]);$body=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);
    $meta=json_decode(trim($err),true);
    if ($code!==0 || !is_array($meta)) throw new RuntimeException('Isolated print worker failed; diagnostics retained privately in memory.');
    return [$body,$meta];
};
foreach (['clearance'=>['clearancePdf','Barangay Clearance'],'certification'=>['certificationPdf','Certification'],'indigency'=>['indigencyPdf','Certificate of Indigency']] as $label=>[$handler,$type]) {
    $base=['handler'=>$handler,'document_type'=>$type,'resident'=>$resident];
    [$walkin,$walkinMeta]=$run(array_replace($base,['request_account_id'=>null,'resident_account_id'=>null]),$label.'-walk-in');
    $check($walkinMeta['status']===200 && str_starts_with($walkin,'%PDF-') && $walkinMeta['data_unchanged'],$label.' existing authorized walk-in flow needs no account');
    foreach (['complete'=>$resident,'handwriting'=>$incomplete,'long-name'=>array_replace($resident,['first_name'=>'SYNTHETIC MARIA JOSEFINA','middle_name'=>'DE LA','last_name'=>'PEÑA SAMPLE'])] as $name=>$data) {
        [$body,$meta]=$run(array_replace($base,['resident'=>$data]),$label.'-'.$name);
        $check($meta['status']===200 && str_starts_with($body,'%PDF-'),$label.' '.$name.' prints');
        $check($meta['data_unchanged'] && $meta['admin_checks']===1,$label.' '.$name.' is authorized/read-only');
        if ($label==='indigency') $check(str_contains($body,'1 0 0 1 326.00 555.00 Tm') && str_contains($body,'1 0 0 1 540.00 555.00 Tm') && str_contains($body,'1 0 0 1 257.00 331.00 Tm'),'Indigency overlays sit on the measured template lines');
        if ($label==='certification') $check(str_contains($body,'1 0 0 1 257.00 346.00 Tm'),'Certification dates sit on the measured template line');
        file_put_contents($out.'/pdfs/'.$label.'-'.$name.'.pdf',$body);
    }
    foreach ([
        'missing-first'=>['resident'=>array_replace($resident,['first_name'=>null])],
        'missing-last'=>['resident'=>array_replace($resident,['last_name'=>''])],
        'missing-purpose'=>['purpose'=>''], 'null-owner'=>['null_resident'=>true],
        'missing-resident'=>['omit_resident'=>true], 'request-missing'=>['omit_request'=>true],
        'wrong-document'=>['document_type'=>'Unrelated'], 'guest'=>['actor'=>'guest'],
        'resident-actor'=>['actor'=>'resident'], 'wrong-method'=>['method'=>'POST'], 'invalid-id'=>['id'=>0],
        'overflow'=>['purpose'=>str_repeat('W',600)],
        'conflicting-account'=>['request_account_id'=>999],
        'unlinked-account'=>['resident_account_id'=>null],
    ] as $case=>$override) {
        [$body,$meta]=$run(array_replace($base,$override),$label.'-'.$case);
        $status=match($case){'request-missing'=>404,'guest'=>401,'resident-actor'=>403,'wrong-method'=>405,default=>422};
        $check($meta['status']===$status && !str_starts_with($body,'%PDF-'),$label.' '.$case.' blocked');
        $check($meta['data_unchanged'],$label.' '.$case.' does not mutate');
    }
    if ($label!=='clearance') foreach (['1990-02-30','9999-01-01','invalid'] as $dob) {
        [$body,$meta]=$run(array_replace($base,['resident'=>array_replace($resident,['birthdate'=>$dob])]),$label.'-dob-'.md5($dob));
        $check($meta['status']===422 && str_contains($body,'birthdate'),$label.' invalid known date cannot create a fabricated age');
    }
}
$issue=new DateTimeImmutable('2026-11-27');
$check(DocumentPrintPolicy::ageOn(null,$issue)==='' && DocumentPrintPolicy::ageOn(' ',$issue)==='','unknown age stays blank');
$check(DocumentPrintPolicy::ageOn('2000-11-28',$issue)==='25','age before birthday remains exact');
$check(DocumentPrintPolicy::ageOn('2000-11-27',$issue)==='26','age on birthday remains exact');
$manila=DocumentPrintPolicy::issueDate(new DateTimeImmutable('2026-11-26T17:00:00Z'));
$check($manila->format('Y-m-d')==='2026-11-27' && $manila->getTimezone()->getName()==='Asia/Manila','issue date uses the barangay calendar day at the UTC date boundary');
$check(DocumentPrintPolicy::ageOn('2026-11-27',$manila)==='0','same-day birthdate is not incorrectly future due to mixed timezones');
try { TemplatePreviewService::renderCertificationPdf(['full_name'=>'SYNTHETIC 漢字'],$issue); $check(false,'unsupported glyph must not be substituted'); }
catch (DocumentPrintLayoutException $e) { $check($e->field==='full_name','unsupported glyph requires template review'); }
foreach ($copy as $name) $check(hash_file('sha256',$root.'/'.$name)===hash_file('sha256',$sandbox.'/'.$name),'source/template unchanged '.$name);
echo json_encode(['passed'=>$checks,'failed'=>0,'synthetic_only'=>true,'database'=>'worker-owned sqlite:memory:',
    'actual_controller_source_copied_exactly'=>true,'transport_extensions_disabled_in_workers'=>true,'pdf_samples'=>9,'artifact_directory'=>$out],JSON_PRETTY_PRINT)."\n";
