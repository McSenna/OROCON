<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
oc05FunctionalDatabase();
$cases=['FacePersistenceSecurityTest.php','IdentityStorageValidationTest.php','IdentityUploadSecurityTest.php','RunPhase5cSecuritySuite.php']; $failed=[];
foreach ($cases as $case) {
    getDatabase()->query('SELECT 1');
    $cmd=[PHP_BINARY,'-n','-d','zend.exception_ignore_args=1','-d','extension_dir=C:/xampp/php/ext',
        '-d','extension=pdo_mysql','-d','extension=mbstring','-d','extension=fileinfo','-d','extension=gd',
        '-d','auto_prepend_file=' . __DIR__ . '/support/FunctionalBootstrap.php',__DIR__ . '/' . $case];
    $p=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($p)) { throw new RuntimeException('Cannot launch identity security group.'); }
    fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($p);
    if (str_contains($out . $err,'[2002]') || str_contains($out . $err,'server has gone away')) { throw new RuntimeException('Database unavailable; testing stopped.'); }
    echo ($code===0?'PASS: ':'FAIL: ') . $case . PHP_EOL;
    if ($code!==0) {
        $failed[]=$case;
        if (preg_match_all('/^(?:FAIL: |Failed child: )([A-Za-z0-9_]+\.php)\s*$/m',$out,$names)) { foreach (array_unique($names[1]) as $name) { echo 'Failed child: ' . $name . PHP_EOL; } }
        echo "Raw group diagnostics suppressed.\n";
    }
    elseif ($case!=='RunPhase5cSecuritySuite.php' && preg_match('/\d+ [^\r\n]*checks passed\./',$out,$summary)) { echo $summary[0] . PHP_EOL; }
}
echo (count($cases)-count($failed)) . "/4 groups passed (39 backend test files including the previous 36-file suite).\n";
exit($failed?1:0);
