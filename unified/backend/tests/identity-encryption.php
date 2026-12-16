<?php
declare(strict_types=1);
require_once __DIR__.'/../services/IdentityEvidenceCipher.php';
$checks=0;
$check=function($ok,$label)use(&$checks){$checks++;if(!$ok)throw new RuntimeException('FAIL: '.$label);};
$reject=function($work,$label)use($check){try{$work();}catch(Throwable){$check(true,$label);return;}$check(false,$label);};
$c=new IdentityEvidenceCipher(str_repeat('F',32),'fictional-key-1');
$reference='uploads/id_verify/'.str_repeat('a',64).'.png';
$binding=['intake_id'=>str_repeat('b',32),'revision'=>1,'side'=>'front'];$bytes='CLEARLY FICTIONAL image bytes for codec testing only';
$sealed=$c->seal($bytes,$reference,$binding);
$check(!str_contains($sealed,$bytes),'no plaintext image in envelope');
$check($c->open($sealed,$reference,$binding)===$bytes,'authenticated roundtrip');
$check($c->seal($bytes,$reference,$binding)!==$sealed,'random nonce');
foreach(['intake_id'=>str_repeat('c',32),'revision'=>2,'side'=>'back']as $k=>$v){$changed=$binding;$changed[$k]=$v;$reject(fn()=>$c->open($sealed,$reference,$changed),'different draft/revision/side');}
$reject(fn()=>$c->open($sealed,str_replace('aaaa','cccc',$reference),$binding),'different storage reference');
$reject(fn()=>(new IdentityEvidenceCipher(str_repeat('G',32),'fictional-key-1'))->open($sealed,$reference,$binding),'wrong encryption key');
$reject(fn()=>(new IdentityEvidenceCipher(str_repeat('F',32),'fictional-key-2'))->open($sealed,$reference,$binding),'wrong key version');
foreach(['iv','tag','body']as $field){$bad=json_decode($sealed,true);$v=base64_decode($bad[$field]);$v[0]=chr(ord($v[0])^1);$bad[$field]=base64_encode($v);$reject(fn()=>$c->open(json_encode($bad),$reference,$binding),'tampered '.$field);}
$reject(fn()=>$c->seal('', $reference,$binding),'empty bytes');
$reject(fn()=>$c->seal(str_repeat('x',4000001),$reference,$binding),'size bound');
$reject(fn()=>$c->seal($bytes,'uploads/id_verify/../../x.png',$binding),'traversal');
$reject(fn()=>$c->open('{}',$reference,$binding),'malformed envelope');
$reject(fn()=>new IdentityEvidenceCipher('short','fictional'),'invalid key');
echo json_encode(['status'=>'PASS','checks'=>$checks,'genuine_images'=>false,'files_written'=>0]),PHP_EOL;
