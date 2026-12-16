<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
if (array_slice($argv,1)!==['--synthetic-dispatch']) { fwrite(STDERR,"Explicit inert synthetic dispatch argument required.\n"); exit(1); }
require_once __DIR__.'/../../tests/support/FunctionalDatabase.php';
require_once __DIR__.'/DeliveryLedger.php';
try {
    $input=json_decode(stream_get_contents(STDIN,8192),true,16,JSON_THROW_ON_ERROR);
    if (!is_array($input) || !is_int($input['attempt_id']??null) || !is_string($input['claim_token']??null)) throw new LedgerRefusal('Invalid claim input.');
    $ledger=new DeliveryLedger(oc05FunctionalDatabase());
    $result=$ledger->deliver($input['attempt_id'],$input['claim_token'],new SyntheticNotificationTransport($input['mock_outcome']??'accepted'));
    echo json_encode(['outcome'=>$result,'synthetic'=>true]),PHP_EOL;
} catch (Throwable $e) { fwrite(STDERR,"Synthetic dispatch refused or interrupted; inspect the durable ledger before recovery.\n"); exit(1); }
