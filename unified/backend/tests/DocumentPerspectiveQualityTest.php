<?php
declare(strict_types=1);
require_once __DIR__.'/../services/DocumentPerspectiveQuality.php';require_once __DIR__.'/../services/DocumentImageQuality.php';require_once __DIR__.'/../services/DocumentTextOrientation.php';
$n=0;$ok=function($v)use(&$n){$n++;if(!$v)throw new RuntimeException('QUALITY_CLOSURE_'.$n);};
$deny=function($f)use($ok){try{$f();}catch(Throwable){$ok(true);return;}$ok(false);};
$fixture=function(array $poly){$im=imagecreatetruecolor(256,180);imagefill($im,0,0,0x141414);imagefilledpolygon($im,$poly,0xb4b4b4);$g=[];
    for($y=0;$y<180;$y++){for($x=0,$row=[];$x<256;$x++)$row[]=imagecolorat($im,$x,$y)&255;$g[]=$row;}imagedestroy($im);return $g;};
$p=['require_four_corners'=>true,'reject_clipped_edges'=>true,'max_perspective_ratio'=>1.15,'min_corner_angle'=>75,'max_skew_degrees'=>5];
$rectangle=DocumentPerspectiveQuality::measure($fixture([30,30,226,30,226,150,30,150]));
$ok($rectangle['status']==='four_corner_candidate');$ok(count($rectangle['corners'])===4);$ok($rectangle['edge_support']>.8);
$ok(DocumentPerspectiveQuality::violations($rectangle,$p)===[]);
$trapezoid=DocumentPerspectiveQuality::measure($fixture([70,25,186,25,230,150,25,150]));
$ok($trapezoid['status']==='four_corner_candidate');$ok($trapezoid['perspective_ratio']>1.5);$ok(in_array('perspective_distortion',DocumentPerspectiveQuality::violations($trapezoid,$p),true));
$clip=DocumentPerspectiveQuality::measure($fixture([0,30,226,30,226,150,0,150]));$ok(in_array('left',$clip['clipped_edges'],true));$ok(in_array('clipped_edges',DocumentPerspectiveQuality::violations($clip,$p),true));
foreach([['right',[30,30,255,30,255,150,30,150]],['top',[30,0,226,0,226,150,30,150]],['bottom',[30,30,226,30,226,179,30,179]]]as[$edge,$points])
    $ok(in_array($edge,DocumentPerspectiveQuality::measure($fixture($points))['clipped_edges'],true));
$rot=DocumentPerspectiveQuality::measure($fixture([45,20,235,65,210,160,20,115]));$ok($rot['status']==='four_corner_candidate');$ok(abs($rot['skew_degrees'])>5);$ok(in_array('document_skew',DocumentPerspectiveQuality::violations($rot,$p),true));
$flat=DocumentPerspectiveQuality::measure(array_fill(0,180,array_fill(0,256,180)));$ok($flat['status']==='unresolved');$ok(in_array('corners_unresolved',DocumentPerspectiveQuality::violations($flat,$p),true));
$ok($rectangle===DocumentPerspectiveQuality::measure($fixture([30,30,226,30,226,150,30,150])));
$deny(fn()=>DocumentPerspectiveQuality::policy(array_replace($p,['max_skew_degrees'=>NAN])));
$deny(fn()=>DocumentPerspectiveQuality::measure([[0,0],[0,0]]));
$orientation=['min_confidence'=>4,'required_rotate_degrees'=>0]; // FICTIONAL threshold, not ID calibration
$ok(DocumentTextOrientation::parse("Rotate: 0\nOrientation confidence: 8.25\n",$orientation)['status']==='accepted');
$ok(DocumentTextOrientation::parse("Rotate: 90\nOrientation confidence: 8.25\n",$orientation)['status']==='retake_required');
$ok(DocumentTextOrientation::parse("Rotate: 0\nOrientation confidence: 1.25\n",$orientation)['status']==='unresolved');
foreach(["Rotate: 0\nRotate: 90\nOrientation confidence: 8\n","Rotate: 0\nOrientation confidence: NaN\n",'no OSD text']as $bad)$ok(DocumentTextOrientation::parse($bad,$orientation)['status']==='unresolved');
$deny(fn()=>DocumentTextOrientation::policy(['min_confidence'=>0,'required_rotate_degrees'=>0]));
$im=imagecreatetruecolor(800,600);imagefill($im,0,0,0x141414);imagefilledpolygon($im,[180,80,630,100,710,490,80,460],0xb4b4b4);
ob_start();imagepng($im);$bytes=ob_get_clean();imagedestroy($im);$policy=DocumentImageQuality::developmentPolicy();
$policy['frame_rules']=['require_boundary'=>true,'min_margin_fraction'=>.01,'min_area_fraction'=>.1,'max_clipped_component_fraction'=>.95,'min_edge_density'=>.001,'orientation'=>'landscape'];
$policy['perspective_rules']=$p;$quality=DocumentImageQuality::measure($bytes,$policy);
$ok($quality['metrics']['perspective_measurements']['status']==='four_corner_candidate');
$ok(!in_array('boundary_unresolved',$quality['reasons'],true));
$ok($quality['authenticity']==='not_assessed');
echo json_encode(['status'=>'PASS','checks'=>$n,'fixtures'=>'generated geometry and synthetic OSD text','actual_Tesseract_OSD'=>'NOT RUN','issued_ID_accuracy'=>'NOT CALIBRATED']),PHP_EOL;
