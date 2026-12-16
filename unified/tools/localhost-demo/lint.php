<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(78);
$base=dirname(__DIR__,2);$files=[];$errors=[];
foreach([$base.'/backend',__DIR__]as $dir){$iterator=new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),static fn($file)=>!$file->isLink()&&(!$file->isDir()||!in_array($file->getFilename(),['vendor','node_modules','uploads','results'],true))));foreach($iterator as $file)if($file->isFile()&&$file->getExtension()==='php')$files[]=$file->getPathname();}
foreach($files as $file)try{token_get_all(file_get_contents($file),TOKEN_PARSE);}catch(ParseError $e){$errors[]=['file'=>str_replace($base.DIRECTORY_SEPARATOR,'',$file),'error'=>$e->getMessage()];}
$report=['status'=>$errors===[]?'PASS':'FAIL','php_version'=>PHP_VERSION,'php_files'=>count($files),'errors'=>$errors,'method'=>'PHP TOKEN_PARSE, source only'];file_put_contents(__DIR__.'/results/php-syntax.json',json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));echo json_encode($report),PHP_EOL;exit($errors===[]?0:1);
