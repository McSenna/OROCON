<?php
declare(strict_types=1);
// Mechanical PNG resizing of supplied/reference-derived art; no image synthesis here.
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(2);
$root=dirname(__DIR__).'/mobile/assets/orobot';if(file_exists($root))throw new RuntimeException('Preserve existing assets.');mkdir($root,0700,true);
$jobs=[['C:/Users/USER/.codex/generated_images/01a1951a-4bd3-79b0-8198-42352beccb94/exec-771ebc65-7741-4518-b7ca-dd4467b4032e.png','avatar-256.png',256],['C:/Users/USER/.codex/generated_images/01a1951a-4bd3-79b0-8198-42352beccb94/exec-771ebc65-7741-4518-b7ca-dd4467b4032e.png','icon-128.png',128],['C:/Users/USER/Downloads/orobot.png','welcome-512.png',512]];
foreach($jobs as [$source,$name,$side]){$im=imagecreatefrompng($source);if(!$im)throw new RuntimeException('Asset read failed.');$out=imagecreatetruecolor($side,$side);imagealphablending($out,false);imagesavealpha($out,true);imagefill($out,0,0,imagecolorallocatealpha($out,0,0,0,127));if(!imagecopyresampled($out,$im,0,0,0,0,$side,$side,imagesx($im),imagesy($im))||!imagepng($out,$root.'/'.$name,9))throw new RuntimeException('Asset encoding failed.');echo json_encode(['asset'=>$name,'pixels'=>$side,'bytes'=>filesize($root.'/'.$name),'sha256'=>hash_file('sha256',$root.'/'.$name)]),PHP_EOL;}
