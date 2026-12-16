<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) exit(2);
// Pure command construction and fixed-source reads only; never launch a decoder.
$checks=0;$failed=0;
$check=static function(bool $ok,string $label) use(&$checks,&$failed): void {
    $checks++;if (!$ok) $failed++;echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;
};
$file=__DIR__.'/../services/ImageDecoderCommand.php';
$check(is_file($file),'portable command builder exists');
if (is_file($file)) {
    require_once $file;
    $check(ImageDecoderCommand::executableCandidate('Linux','/usr/lib/php/20230831','/usr/bin')==='/usr/bin/php','Linux uses compiled CLI directory, never Apache executable or PATH');
    $check(ImageDecoderCommand::executableCandidate('Windows','C:/xampp/php/ext','C:/php')==='C:/xampp/php/php.exe','Windows retains existing XAMPP resolution');
    $check(ImageDecoderCommand::executableCandidate('Windows','C:\\xampp\\php\\ext','C:\\php')==='C:/xampp/php/php.exe','Windows separators are normalized');
    foreach ([['Linux','relative/ext','/usr/bin'],['Linux','/usr/lib/php','relative/bin'],['Unknown','/ext','/bin']] as $input) {
        try { ImageDecoderCommand::executableCandidate(...$input);$check(false,'invalid runtime path refused'); }
        catch (InvalidArgumentException) { $check(true,'invalid runtime path refused'); }
    }
    foreach (['','--identity-original','--profile-original'] as $mode) {
        $cmd=ImageDecoderCommand::arguments('/usr/bin/php8.3','/usr/lib/php/20230831',$mode);
        $check($cmd[0]==='/usr/bin/php8.3' && $cmd[1]==='-n','absolute CLI uses isolated INI');
        foreach (['extension=gd','memory_limit=192M','max_execution_time=10','allow_url_fopen=0','allow_url_include=0','display_errors=0'] as $arg) $check(in_array($arg,$cmd,true),'decoder constraint retained: '.$arg);
        $script=str_replace('\\','/',realpath(__DIR__.'/../services/ComplaintImageDecoder.php'));
        $normalized=array_map(static fn($arg)=>str_replace('\\','/',$arg),$cmd);
        $check(in_array($script,$normalized,true),'fixed decoder script only');
        $check($mode===''?end($normalized)===$script:end($cmd)===$mode,'original/normalized mode preserved');
        $disabled=current(array_filter($cmd,static fn($arg)=>str_starts_with($arg,'disable_functions=')));
        $check(is_string($disabled) && str_contains($disabled,'proc_open') && str_contains($disabled,'mail') && str_contains($disabled,'stream_socket_client'),'nested process and delivery restrictions retained');
    }
    try { ImageDecoderCommand::arguments('/usr/bin/php','/usr/lib/php','--arbitrary');$check(false,'unknown decoder mode refused'); }
    catch (InvalidArgumentException) { $check(true,'unknown decoder mode refused'); }
    $check(!function_exists('proc_open') && ImageDecoderCommand::forRuntime()===null,'unavailable process adapter fails closed without filesystem/runtime probing');
}
foreach (['IdentityUploadService','ComplaintEvidenceService'] as $service) {
    $source=file_get_contents(__DIR__.'/../services/'.$service.'.php');
    $check(str_contains($source,'ImageDecoderCommand::forRuntime('),'real '.$service.' uses portable command resolver');
    $check(!str_contains($source,"'/php.exe'"),'real '.$service.' has no Windows-only resolver');
}
echo "$checks decoder command checks; $failed failed. No subprocess or image execution.\n";
exit($failed?1:0);
