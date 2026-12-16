<?php
declare(strict_types=1);
// Tokenize only the pinned public source projection; never include application code.
// No configuration, database, network, environment values or request bodies are read.
if (PHP_SAPI !== 'cli' || $argc !== 3) exit(2);
$root = realpath($argv[1]);
if ($root === false) exit(2);
$manifest = $root.'/LINUX-SHA256SUMS.txt';
if (!hash_equals($argv[2], hash_file('sha256', $manifest))) exit(2);
$extensions = []; $files = 0; $called = []; $classes = []; $fontData = 0;
$skip = [T_WHITESPACE,T_COMMENT,T_DOC_COMMENT];
foreach (file($manifest, FILE_IGNORE_NEW_LINES) as $row) {
    [$pin,$name] = explode('  ', $row, 2);
    if (!str_ends_with($name,'.php')) continue;
    if (str_contains($name,'..') || str_contains($name,'\\') || str_starts_with($name,'/')) exit(2);
    $file=$root.'/'.$name;
    if (!hash_equals($pin,hash_file('sha256',$file))) exit(2);
    // Bundled font metric/CID tables are data, not executable feature code.
    if (str_contains($name,'/vendor/tecnickcom/tcpdf/fonts/')) { $fontData++; continue; }
    unset($tokens);
    $tokens=array_values(array_filter(token_get_all(file_get_contents($file)),static fn($t)=>!is_array($t)||!in_array($t[0],$skip,true)));
    $files++;
    foreach ($tokens as $i=>$token) {
        if (!is_array($token)||!in_array($token[0],[T_STRING,T_NAME_FULLY_QUALIFIED,T_NAME_QUALIFIED],true)) continue;
        $word=ltrim($token[1],'\\');$prev=$tokens[$i-1]??null;$next=$tokens[$i+1]??null;
        $prevId=is_array($prev)?$prev[0]:$prev;$nextId=is_array($next)?$next[0]:$next;
        if ($next==='(' && !in_array($prevId,[T_OBJECT_OPERATOR,T_NULLSAFE_OBJECT_OPERATOR,T_DOUBLE_COLON,T_FUNCTION,T_NEW],true)) {
            if (!function_exists($word)) continue;
            $r=new ReflectionFunction($word);
            if (!$r->isInternal()) continue;
            $ext=$r->getExtensionName()?:'Core';
            $extensions[$ext]['functions'][strtolower($word)][$name]=true;
            $called[strtolower($word)]=true;
        }
        if (($prevId===T_NEW||$nextId===T_DOUBLE_COLON) && class_exists($word,false)) {
            $r=new ReflectionClass($word);
            if (!$r->isInternal()) continue;
            $ext=$r->getExtensionName()?:'Core';
            $extensions[$ext]['classes'][$word][$name]=true;$classes[$word]=true;
        }
    }
}
ksort($extensions);
foreach ($extensions as &$group) {
    foreach ($group as &$items) {
        ksort($items);
        foreach ($items as &$locations) $locations=array_keys($locations);
        unset($locations);
    }
    unset($items);
}
unset($group);
$summary=[];
foreach($extensions as $name=>$group)$summary[$name]=['functions'=>array_keys($group['functions']??[]),'classes'=>array_keys($group['classes']??[])];
$feature=[];
foreach($extensions as $name=>$group)foreach($group as $kind=>$members)foreach($members as $symbol=>$locations){
    foreach($locations as $location)if(preg_match('~^backend/(?:controllers|services|helpers|config|integration)/~',$location)&&!str_contains($location,'/tests/')){
        $feature[$name][$kind][]=$symbol;break;
    }
}
echo json_encode(['php_files'=>$files,'verified_font_data_files'=>$fontData,'native_functions'=>count($called),'native_classes'=>count($classes),'extensions'=>$summary,'feature_dependencies'=>$feature,'scope'=>'Static native calls resolvable in local PHP; conditional/vendor/test calls included, dynamic dispatch and unavailable local extensions need separate review. Font metric/CID data excluded from tokenization.','application_executed'=>false,'database_connections'=>0,'network_requests'=>0],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),PHP_EOL;
