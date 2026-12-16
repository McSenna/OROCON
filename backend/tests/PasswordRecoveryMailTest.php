<?php
declare(strict_types=1);
require_once __DIR__.'/../services/MailService.php';

$checks=0;$check=static function(bool $condition,string $case)use(&$checks):void{if(!$condition)throw new RuntimeException('FAIL: '.$case);$checks++;};
$code='314159';
$known=MailService::passwordRecoveryEmail($code);
$unknown=MailService::passwordRecoveryEmail(null);
$check(str_contains($known['body'],$code),'eligible account receives the generated recovery code in message content');
$check(!str_contains(json_encode($known['payload'],JSON_THROW_ON_ERROR),$code),'persisted mail payload never includes the recovery code');
$check(!str_contains($known['audit_summary'],$code),'notification audit summary excludes recovery code');
$check(!str_contains($unknown['body'],$code)&&str_contains($unknown['body'],'If an OroConnect account matches'),'unknown address receives only generic recovery instructions');
$check($known['payload']===$unknown['payload']&&$known['audit_summary']===$unknown['audit_summary'],'known and unknown mail logging is indistinguishable and redacted');
echo $checks." password recovery inert-mail content checks passed.\n";
