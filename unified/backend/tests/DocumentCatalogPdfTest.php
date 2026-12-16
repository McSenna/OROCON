<?php
declare(strict_types=1);
require __DIR__.'/DocumentComplianceTest.php';require_once __DIR__.'/../services/DocumentServiceCatalog.php';require_once __DIR__.'/../services/PaymentRecordPdf.php';
$start=$checks;
$db->exec('ALTER TABLE document_types ADD COLUMN id INTEGER');$db->exec('ALTER TABLE document_types ADD COLUMN description TEXT');
$db->exec("INSERT INTO document_types(name,is_active,id) VALUES('Unsupported historical type',1,4)");
$v=DocumentServiceCatalog::read($db,$policy);
check(count($v)===3,'exact canonical services despite historical fourth type');
check(count(array_filter($v,fn($t)=>$t['name']===$type&&$t['fee']['amount_centavos']===15000&&$t['policy']['configured']))===1,'catalogue uses same real PDO for current fee and policy hash');
check(!DocumentServiceCatalog::read($db)[0]['policy']['configured'],'no requirements invented without approved policy');
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-payment-pdf-test-'.bin2hex(random_bytes(8));mkdir($root,0700);
try{
    $id=$db->query('SELECT id FROM document_receipts WHERE request_id=100')->fetchColumn();$v=$s->ownedReceipt(2,$id);
    $body=PaymentRecordPdf::render($v,$root);check(str_starts_with($body,'%PDF-')&&strlen($body)>1000,'installed TCPDF actually generates bounded payment PDF');
    check(!str_contains($body,'SYNTHETIC-compliance-payment-100'),'ledger reference absent from PDF');
    rejects(fn()=>PaymentRecordPdf::render($v,__DIR__),'web-root scratch rejected');
}finally{foreach(glob($root.DIRECTORY_SEPARATOR.'*')as $file)unlink($file);rmdir($root);}
echo json_encode(['status'=>'PASS','additional_checks'=>$checks-$start,'total_checks'=>$checks,'pdf'=>'actual TCPDF bytes, not print-dialog acceptance','network_calls'=>0]),PHP_EOL;
