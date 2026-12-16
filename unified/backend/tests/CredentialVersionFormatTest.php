<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/../helpers/credential_version.php';
$checks=0;
foreach([0,'0',1,'1','9223372036854775808',CredentialVersion::MAX]as$value){if(CredentialVersion::normalize($value)!==(string)$value)exit(1);$checks++;}
foreach([null,false,true,-1,0.0,[],new stdClass(),'','00','01','-0','+0',' 0','0 ','1e0','18446744073709551616','999999999999999999999']as$value){if(CredentialVersion::normalize($value)!==null)exit(1);$checks++;}
if(!CredentialVersion::equal(0,'0') || CredentialVersion::equal(null,null) || CredentialVersion::equal('0','1'))exit(1);
$checks++;
echo "$checks canonical credential-version checks passed.\n";
