<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeCScope.php';
if(PHP_SAPI!=='cli')exit(2);
$fixtures=[
 'national'=>['national_id','synthetic-national-front',["SYNTHETIC NATIONAL ID - NOT AN ID","First Name: ANA","Last Name: SAMPLE","Date of Birth: 1990-01-23","PCN: 1234-5678-9012-3456","Address: SYNTHETIC STREET"]],
 'driver'=>['drivers_license','synthetic-driver-front',["SYNTHETIC DRIVER'S LICENSE - NOT AN ID","First Name: ANA","Last Name: SAMPLE","Date of Birth: 1990-01-23","License Number: A01-23-456789","Address: SYNTHETIC STREET"]],
 'postal'=>['postal_id','synthetic-postal-provisional',["SYNTHETIC POSTAL ID - NOT AN ID","Full Name: FICTIONAL EXAMPLE","Date of Birth: 1990-01-23","PRN: TEST123456","Address: SYNTHETIC STREET"]],
];
$manifest=[];$root=RegistrationIntakeCScope::root();
foreach($fixtures as $name=>[$type,$profile,$lines]) {
    $i=imagecreatetruecolor(1500,900);$white=imagecolorallocate($i,255,255,255);$black=imagecolorallocate($i,0,0,0);imagefill($i,0,0,$white);
    imagettftext($i,26,0,40,55,$black,'C:/Windows/Fonts/arial.ttf','TEST DATA - NOT AN ID');
    foreach($lines as $index=>$text)imagettftext($i,26,0,40,125+$index*85,$black,'C:/Windows/Fonts/arial.ttf',$text);
    imagettftext($i,24,0,40,815,$black,'C:/Windows/Fonts/arial.ttf','FICTIONAL PERSON / NO ISSUER / SYNTHETIC LAYOUT');
    $path=$root.'/fixtures/'.$name.'.png';imagepng($i,$path);imagedestroy($i);
    $manifest[$name]=['id_type'=>$type,'profile_id'=>$profile,'sha256'=>hash_file('sha256',$path),'expected_fields'=>['birthdate'=>'1990-01-23']];
}
file_put_contents($root.'/fixtures/manifest.json',json_encode($manifest,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo "C_THREE_MARKED_SYNTHETIC_LAYOUTS_CREATED_NO_ISSUER_CLAIM\n";
