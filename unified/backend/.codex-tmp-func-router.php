<?php
// Loopback-only functional test router. No public binding.
$path=parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$_SERVER['SCRIPT_NAME']='/oroconnect/backend/func_test.php';
$_SERVER['PATH_INFO']='';
if(str_starts_with($path,'/api/index.php')){
  $suffix=substr($path,strlen('/api/index.php'));
  if($suffix!==''&&str_starts_with($suffix,'/'))$_SERVER['PATH_INFO']=substr($suffix,1);
}
return require __DIR__.'/func_test.php';
