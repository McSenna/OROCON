<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeB2Scope.php';
if(PHP_SAPI!=='cli')exit(2);
$root=RegistrationIntakeB2Scope::root().'/fixtures';
if(!is_dir($root) || is_link($root))exit(2);
$image=imagecreatetruecolor(640,400);
imagefill($image,0,0,imagecolorallocate($image,210,230,240));
imagestring($image,5,30,80,'SYNTHETIC TEST - NOT AN ID',imagecolorallocate($image,5,5,5));
imagestring($image,5,30,130,'No resident / no issuer / B2 only',imagecolorallocate($image,5,5,5));
imagepng($image,$root.'/synthetic.png');imagejpeg($image,$root.'/synthetic.jpg',90);imagedestroy($image);
echo "B2_MARKED_SYNTHETIC_FIXTURES_CREATED\n";
