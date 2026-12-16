<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
// Exact-match inventory only. Credential values never enter argv, output,
// diagnostic text or a report. This does not certify absence of encoded copies.
$root=dirname(__DIR__,3);
$local=require $root . '/backend/config/notifications.local.php';
$needles=[];
foreach (['OROCONNECT_SMTP_PASSWORD','OROCONNECT_SMS_API_KEY'] as $key) {
    if (!is_string($local[$key]??null) || strlen($local[$key])<8) { throw new RuntimeException('Credential inventory input refused.'); }
    $needles[]=$local[$key];
}
$matches=static function(string $bytes) use ($needles): bool {
    foreach ($needles as $needle) { if (str_contains($bytes,$needle)) { return true; } } return false;
};
$stats=['workspace_files_scanned'=>0,'workspace_matching_paths'=>[], 'local_log_files_scanned'=>0,
    'local_log_matching_paths'=>[],'history_blobs_scanned'=>0,'history_matching_paths'=>[], 'unreadable_or_oversize'=>0];
$skip=['.git','node_modules','vendor','uploads','uploads_func_test','uploads_e2e_test','masterlist-import','dist','build','.expo'];
$directory=new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS);
$filter=new RecursiveCallbackFilterIterator($directory,static function($item) use ($skip): bool {
    return !$item->isDir() || !in_array($item->getFilename(),$skip,true);
});
foreach (new RecursiveIteratorIterator($filter) as $file) {
    if (!$file->isFile() || (!preg_match('/\.(php|js|jsx|ts|tsx|md|txt|json|env|log|ini|yaml|yml|html|bak|old)\z/i',$file->getFilename())
        && !str_starts_with($file->getFilename(),'.env'))) { continue; }
    if ($file->getSize()>20000000 || !$file->isReadable()) { $stats['unreadable_or_oversize']++; continue; }
    $stats['workspace_files_scanned']++;
    if ($matches(file_get_contents($file->getPathname()))) {
        $stats['workspace_matching_paths'][]=str_replace('\\','/',substr($file->getPathname(),strlen($root)+1));
    }
}
foreach (['C:/xampp/apache/logs/access.log','C:/xampp/apache/logs/error.log','C:/xampp/apache/logs/ssl_request.log',
    'C:/xampp/php/logs/php_error_log',$root . '/backend/error_log'] as $file) {
    if (!is_file($file)) { continue; }
    if (!is_readable($file) || filesize($file)>20000000) { $stats['unreadable_or_oversize']++; continue; }
    $stats['local_log_files_scanned']++;
    if ($matches(file_get_contents($file))) { $stats['local_log_matching_paths'][]=$file; }
}
$git=static function(array $cmd) use ($root): string {
    $p=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root);
    if (!is_resource($p)) { throw new RuntimeException('Read-only Git inventory failed.'); }
    fclose($pipes[0]); $out=stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($p)!==0) { throw new RuntimeException('Read-only Git inventory failed.'); } return $out;
};
$objects=explode("\n",trim($git(['git','rev-list','--objects','--all'])));
$p=proc_open(['git','cat-file','--batch'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root);
if (!is_resource($p)) { throw new RuntimeException('Read-only history inventory failed.'); }
try {
    foreach ($objects as $line) {
        [$id,$path]=array_pad(explode(' ',$line,2),2,'');
        if (!preg_match('/\A[0-9a-f]{40}\z/',$id)) { continue; }
        fwrite($pipes[0],$id . "\n"); $header=trim((string)fgets($pipes[1]));
        if (!preg_match('/\A[0-9a-f]{40} (blob|tree|commit|tag) ([0-9]+)\z/',$header,$m)) { throw new RuntimeException('History object response refused.'); }
        $remaining=(int)$m[2]; $contents='';
        while ($remaining>0) {
            $chunk=fread($pipes[1],min(65536,$remaining));
            if ($chunk===false || $chunk==='') { throw new RuntimeException('History object read failed.'); }
            $remaining-=strlen($chunk); if ($m[1]==='blob') { $contents.=$chunk; }
        }
        fread($pipes[1],1);
        if ($m[1]==='blob') { $stats['history_blobs_scanned']++; if ($matches($contents)) { $stats['history_matching_paths'][]=$path; } }
    }
} finally { fclose($pipes[0]); fclose($pipes[1]); fclose($pipes[2]); proc_close($p); }
echo json_encode($stats,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),PHP_EOL;
