<?php
declare(strict_types=1);
namespace OroConnectIdentityDecoderTest {
    function state(): object { return $GLOBALS['identityDecoderState']; }
    function oroconnect_uploads_root(): string { ++state()->storageCalls; throw new \RuntimeException('PRIVATE storage configuration'); }
    final class ImageDecoderCommand { public static function forRuntime(string $mode=''): array { return ['inert-decoder']; } }
    function proc_open(array $command,array $descriptors,?array &$pipes,$cwd,$env,array $options) {
        $pipes=[];
        foreach (['',state()->output,'PRIVATE native diagnostics'] as $bytes) { $stream=fopen('php://memory','w+b'); fwrite($stream,$bytes); rewind($stream); $pipes[]=$stream; }
        return fopen('php://memory','w+b');
    }
    function proc_close($process): int { fclose($process); return state()->code; }
}
namespace {
    if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[] || function_exists('proc_open')) exit(2);
    require_once __DIR__.'/../services/IdentityUploadException.php';
    $source=file_get_contents(__DIR__.'/../services/IdentityUploadService.php');
    eval('namespace OroConnectIdentityDecoderTest; use RuntimeException; use Throwable; use IdentityUploadException; '.substr($source,strpos($source,'class IdentityUploadService')));
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
    $checks=0;
    foreach ([[2,'',422],[3,'',503],[127,'',503],[255,'',503],[0,'',503],[0,'not original bytes',422],[0,$png,503]] as [$code,$output,$status]) {
        $GLOBALS['identityDecoderState']=(object)['code'=>$code,'output'=>$output,'storageCalls'=>0];
        try { OroConnectIdentityDecoderTest\IdentityUploadService::store(['bytes'=>$png,'extension'=>'png'],'ids'); throw new RuntimeException('FAIL: invalid outcome accepted.'); }
        catch (IdentityUploadException $e) {
            if ($e->httpStatus!==$status || str_contains($e->getMessage(),'PRIVATE')) throw new RuntimeException('FAIL: decoder/storage outcome classification.');
            ++$checks;
        }
        if ($GLOBALS['identityDecoderState']->storageCalls!==($code===0 && $output===$png?1:0)) throw new RuntimeException('FAIL: invalid image reached storage.');
        ++$checks;
    }
    echo "$checks database-free decoder outcome and storage refusal checks passed.\n";
}
