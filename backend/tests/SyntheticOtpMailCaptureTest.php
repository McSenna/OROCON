<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) exit(2);
// Reads declarations/source only. No env, config, filesystem writes or services.
$checks=0;$failed=0;
$check=static function(bool $ok,string $label) use(&$checks,&$failed): void {
    ++$checks;if (!$ok) ++$failed;echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;
};
$path=__DIR__.'/support/SyntheticOtpMailCapture.php';
$check(is_file($path),'inert OTP adapter exists');
if (is_file($path)) {
    require_once $path;
    $manifest=['run_id'=>str_repeat('a',64),'recipients'=>['resident@synthetic.invalid','admin@synthetic.invalid'],
        'not_before'=>1000,'expires_at'=>1600,'retention_seconds'=>120,'max_messages'=>2];
    $capture=SyntheticOtpMailCapture::disabled();
    $check(!$capture->send('registration','resident@synthetic.invalid','123456',1001) && $capture->messages(1001)===[],'capture disabled by default');
    foreach ([[],['staging'=>true],['verified'=>true],$manifest,['OROCONNECT_ENV'=>'staging','OROCONNECT_STAGING_ACTIVE'=>true],
        ['host'=>'127.0.0.1','port'=>'3317','directory'=>'synthetic','identity_verified'=>true]] as $claims) {
        try { SyntheticOtpMailCapture::forRuntime($claims);$check(false,'runtime activation unavailable'); }
        catch (RuntimeException $e) { $check($e->getMessage()==='Independent OTP capture activation and private storage are unavailable.','missing/forged/self-reported runtime identity cannot activate capture'); }
    }
    $capture=SyntheticOtpMailCapture::forContractTest($manifest);
    foreach (['person@gmail.com','other@synthetic.invalid','admin@synthetic.test','Resident@synthetic.invalid',"admin@synthetic.invalid\r\nBcc: x",'admin@sub.synthetic.invalid'] as $email) {
        $check(!$capture->send('registration',$email,'123456',1001),'real/unrecognized/nonexact recipient refused');
    }
    foreach (['','12345','1234567','abcdef',"12345\n",'１２３４５６'] as $otp) $check(!$capture->send('registration','resident@synthetic.invalid',$otp,1001),'invalid code refused');
    $check(!$capture->send('welcome','resident@synthetic.invalid','123456',1001),'non-OTP notification purpose refused');
    $check(!$capture->send('registration','resident@synthetic.invalid',null,1001),'null registration OTP refused');
    $check(!$capture->send('admin_login','admin@synthetic.invalid',null,1001),'null admin OTP refused');
    $check($capture->send('registration','resident@synthetic.invalid','123456',1001),'allowlisted synthetic OTP captured in memory');
    $record=$capture->messages(1001)[0];
    $check($record['otp']==='123456' && $record['run_id']===$manifest['run_id'] && $record['expires_at']===1121,'private memory record bound to run and bounded retention');
    $check($capture->send('admin_login','admin@synthetic.invalid','654321',1002),'second allowed OTP captured');
    $check(!$capture->send('registration','resident@synthetic.invalid','111111',1003) && count($capture->messages(1003))===2,'full capture fails without overwrite or delivery fallback');
    $check($capture->messages(1122)===[],'expired capture records pruned');
    $check(!$capture->send('registration','resident@synthetic.invalid','123456',1004),'backward clock refuses rather than reviving data');
    $check($capture->send('password_recovery','resident@synthetic.invalid',null,1123),'nullable recovery notice accepted without inventing an OTP');
    $check(($capture->messages(1123)[0]['otp']??null)===null,'recovery decoy contains no code');
    $check($capture->messages(1600)===[] && !$capture->send('registration','resident@synthetic.invalid','123456',1600),'run expiry refuses and hides all retained data');
    $capture=SyntheticOtpMailCapture::forContractTest($manifest);
    $check($capture->send('registration','resident@synthetic.invalid','123456',1599)
        && $capture->messages(1599)[0]['expires_at']===1600,'retention cannot extend beyond the fixture run');
    $check($capture->messages(1600)===[],'last-second capture expires at the exact run boundary');
    $capture=SyntheticOtpMailCapture::forContractTest($manifest);
    $check(!$capture->send('registration','resident@synthetic.invalid','123456',999),'pre-run capture refused');
    $capture->send('registration','resident@synthetic.invalid','987654',1001);
    $check(json_encode($capture)==='{}','ordinary JSON serialization exposes no capture data');
    ob_start();var_dump($capture);$debug=ob_get_clean();
    $check(!str_contains($debug,'987654') && !str_contains($debug,'resident@'),'ordinary object debug contains no code or recipient');
    try { serialize($capture);$check(false,'serialization refused'); }
    catch (LogicException $e) { $check(!str_contains($e->getMessage(),'987654'),'serialization cannot persist plaintext OTP accidentally'); }
    foreach ([['recipients'=>[]],['recipients'=>['real@gmail.com']],['recipients'=>['a@synthetic.invalid','a@synthetic.invalid']],
        ['retention_seconds'=>0],['retention_seconds'=>301],['max_messages'=>0],['max_messages'=>65],['expires_at'=>1000],
        ['expires_at'=>5000],['run_id'=>'caller-flag'],['verified'=>true]] as $bad) {
        try { SyntheticOtpMailCapture::forContractTest(array_replace($manifest,$bad));$check(false,'invalid fixture manifest refused'); }
        catch (InvalidArgumentException) { $check(true,'invalid/extra caller fixture claims refused'); }
    }
    $source=file_get_contents($path);
    foreach (['getenv(', 'putenv(', 'new PDO', 'fopen(', 'file_put_contents(', 'error_log(', 'curl_', 'fsockopen(', 'mail(', 'MailService::', 'SMSService::'] as $forbidden) {
        $check(!str_contains($source,$forbidden),'adapter has no ambient/provider/write boundary: '.$forbidden);
    }
    foreach (['AuthController.php','PasswordRecoveryController.php'] as $controller) {
        $check(!str_contains(file_get_contents(__DIR__.'/../controllers/'.$controller),'SyntheticOtpMailCapture'),'ordinary controller does not install test capture');
    }
    $check(!str_contains(file_get_contents(__DIR__.'/../services/MailService.php'),'SyntheticOtpMailCapture'),'production MailService unchanged and has no capture fallback hook');
}
echo "$checks synthetic OTP capture checks; $failed failed. Memory only, no activation or delivery.\n";
exit($failed?1:0);
