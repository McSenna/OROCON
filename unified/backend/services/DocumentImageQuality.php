<?php
declare(strict_types=1);

/** Measured image quality, never authenticity, identity or eligibility.
 * Operates on bounded downsampled luminance. Geometry is a candidate assessment;
 * profile/calibration controls admission. Glare remains uncertain and Tesseract
 * text orientation is a separate bounded OCR step. Never genuine ID accuracy.
 */
final class DocumentImageQuality
{
    public const VERSION='document-quality.v3';
    public static function developmentPolicy():array
    {
        return ['version'=>'provisional-dev-v1','calibrated'=>false,'calibration_sha256'=>null,
            'min_short_edge'=>300,'min_long_edge'=>480,'max_pixels'=>20000000,'sample_edge'=>256,
            'laplacian_min'=>25,'mean_min'=>35,'mean_max'=>253,'dark_fraction_max'=>0.85,
            'bright_fraction_max'=>0.98,'glare_fraction_hint'=>0.12,'edge_contrast_min'=>8];
    }
    public static function validatePolicy(array $p,bool $genuine=false):array
    {
        if(array_diff(array_keys($p),[...array_keys(self::developmentPolicy()),'frame_rules','perspective_rules'])!==[]
            ||count(array_diff(array_keys(self::developmentPolicy()),array_keys($p)))!==0||!is_string($p['version']??null)
            ||!preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$p['version'])||!is_bool($p['calibrated']??null))
            throw new RuntimeException('INTAKE_QUALITY_POLICY_REQUIRED');
        foreach(['min_short_edge'=>[1,8000],'min_long_edge'=>[1,8000],'max_pixels'=>[1,20000000],'sample_edge'=>[128,512]]as $k=>$range)
            if(!is_int($p[$k]??null)||$p[$k]<$range[0]||$p[$k]>$range[1])throw new RuntimeException('INTAKE_QUALITY_POLICY_REQUIRED');
        foreach(['laplacian_min'=>[0.01,1000000],'mean_min'=>[0,254],'mean_max'=>[1,255],
            'dark_fraction_max'=>[0.01,1],'bright_fraction_max'=>[0.01,1],'glare_fraction_hint'=>[0.01,1],'edge_contrast_min'=>[0.01,255]]as $k=>$range)
            if((!is_int($p[$k]??null)&&!is_float($p[$k]??null))||!is_finite((float)$p[$k])||$p[$k]<$range[0]||$p[$k]>$range[1])
                throw new RuntimeException('INTAKE_QUALITY_POLICY_REQUIRED');
        if($p['min_short_edge']>$p['min_long_edge']||$p['mean_min']>=$p['mean_max']
            ||$p['min_short_edge']*$p['min_long_edge']>$p['max_pixels'])throw new RuntimeException('INTAKE_QUALITY_POLICY_REQUIRED');
        if(($p['calibrated']||$genuine)&&(!is_string($p['calibration_sha256']??null)
            ||!preg_match('/^[a-f0-9]{64}$/D',$p['calibration_sha256'])||!$p['calibrated']))
            throw new RuntimeException('INTAKE_QUALITY_CALIBRATION_REQUIRED');
        if(!$p['calibrated']&&$p['calibration_sha256']!==null)throw new RuntimeException('INTAKE_QUALITY_POLICY_REQUIRED');
        if(array_key_exists('frame_rules',$p)){
            require_once __DIR__.'/DocumentFrameQuality.php';
            if(!is_array($p['frame_rules']))throw new RuntimeException('INTAKE_FRAME_POLICY_REQUIRED');
            DocumentFrameQuality::rules($p['frame_rules']);
        }
        if(array_key_exists('perspective_rules',$p)){
            require_once __DIR__.'/DocumentPerspectiveQuality.php';
            if(!is_array($p['perspective_rules']))throw new RuntimeException('INTAKE_PERSPECTIVE_POLICY_REQUIRED');
            DocumentPerspectiveQuality::policy($p['perspective_rules']);
        }
        return $p;
    }
    /** Call in the isolated fixed decoder process for untrusted uploads. */
    public static function measure(#[SensitiveParameter]string $bytes,array $policy):array
    {
        $p=self::validatePolicy($policy);$reasons=[];$hints=[];$metrics=[];
        $out=['detector'=>self::VERSION,'policy_version'=>$p['version'],
            'policy_sha256'=>hash('sha256',json_encode($p,JSON_THROW_ON_ERROR)),
            'calibrated'=>$p['calibrated'],'content_sha256'=>hash('sha256',$bytes)];
        if($bytes===''||strlen($bytes)>4000000)return self::finish($out,['invalid_image'],[],[]);
        set_error_handler(static fn():bool=>true);
        try{$info=getimagesizefromstring($bytes);}finally{restore_error_handler();}
        if(!$info||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG],true))return self::finish($out,['invalid_image'],[],[]);
        [$width,$height]=$info;
        if($width<1||$height<1||$width>2400||$height>2400||$width*$height>$p['max_pixels'])
            return self::finish($out,['invalid_dimensions'],[],[]);
        if(($info[2]===IMAGETYPE_JPEG&&!str_ends_with($bytes,"\xff\xd9"))
            ||($info[2]===IMAGETYPE_PNG&&!str_ends_with($bytes,"\0\0\0\0IEND\xaeB`\x82")))
            return self::finish($out,['invalid_image'],[],[]);
        $orientation=1;
        if($info[2]===IMAGETYPE_JPEG){
            require_once __DIR__.'/RegistrationDocumentImage.php';
            try{$orientation=RegistrationDocumentImage::orientation($bytes);}catch(Throwable){return self::finish($out,['invalid_image'],[],[]);}
        }
        if(!function_exists('imagecreatefromstring'))throw new RuntimeException('INTAKE_QUALITY_UNAVAILABLE');
        // A recovered/truncated image warning is a failure, never a valid decode.
        set_error_handler(static function():never{throw new RuntimeException('DECODE_FAILED');});
        try{$image=imagecreatefromstring($bytes);}catch(Throwable){return self::finish($out,['invalid_image'],[],[]);}
        finally{restore_error_handler();}
        if(!$image)return self::finish($out,['invalid_image'],[],[]);
        $sample=null;
        try{
            if(min($width,$height)<$p['min_short_edge']||max($width,$height)<$p['min_long_edge'])$reasons[]='too_small';
            $scale=min(1,$p['sample_edge']/max($width,$height));$w=max(3,(int)round($width*$scale));$h=max(3,(int)round($height*$scale));
            $sample=imagecreatetruecolor($w,$h);imagefill($sample,0,0,0xffffff);
            if(!imagecopyresampled($sample,$image,0,0,0,0,$w,$h,$width,$height))throw new RuntimeException('INTAKE_QUALITY_UNAVAILABLE');
            $gray=[];$total=0;$dark=0;$bright=0;$clip=0;$border=0;$borderN=0;$inside=0;$insideN=0;
            for($y=0;$y<$h;$y++){ $row=[];for($x=0;$x<$w;$x++){
                $c=imagecolorat($sample,$x,$y);$v=(int)round(0.2126*(($c>>16)&255)+0.7152*(($c>>8)&255)+0.0722*($c&255));
                $row[]=$v;$total+=$v;$dark+=(int)($v<=25);$bright+=(int)($v>=240);$clip+=(int)($v>=250);
                if($x<3||$y<3||$x>=$w-3||$y>=$h-3){$border+=$v;$borderN++;}else{$inside+=$v;$insideN++;}
            }$gray[]=$row;}
            $sum=0;$squares=0;$n=0;
            for($y=1;$y<$h-1;$y++)for($x=1;$x<$w-1;$x++){
                $v=4*$gray[$y][$x]-$gray[$y-1][$x]-$gray[$y+1][$x]-$gray[$y][$x-1]-$gray[$y][$x+1];
                $sum+=$v;$squares+=$v*$v;$n++;
            }
            $mean=$total/($w*$h);$variance=max(0,$squares/$n-($sum/$n)**2);
            $metrics=['width'=>$width,'height'=>$height,'mean_luminance'=>round($mean,3),
                'laplacian_variance'=>round($variance,3),'dark_fraction'=>round($dark/($w*$h),5),
                'bright_fraction'=>round($bright/($w*$h),5),'clipped_fraction'=>round($clip/($w*$h),5),
                'border_mean_contrast'=>round(abs($border/max(1,$borderN)-$inside/max(1,$insideN)),3)];
            if($variance<$p['laplacian_min'])$reasons[]='low_focus';
            if($mean<$p['mean_min']||$metrics['dark_fraction']>$p['dark_fraction_max'])$reasons[]='too_dark';
            if($mean>$p['mean_max']||$metrics['bright_fraction']>$p['bright_fraction_max'])$reasons[]='too_bright';
            if($metrics['clipped_fraction']>=$p['glare_fraction_hint']&&$metrics['clipped_fraction']<0.8)$hints[]='possible_reflection';
            if($metrics['border_mean_contrast']<$p['edge_contrast_min'])$hints[]='framing_unconfirmed';
            $metrics['aspect_orientation']=$width>=$height?'landscape':'portrait';
            $metrics['exif_orientation']=$orientation;
            require_once __DIR__.'/DocumentFrameQuality.php';
            $frame=DocumentFrameQuality::measure($gray);$metrics['frame_measurements']=$frame;
            require_once __DIR__.'/DocumentPerspectiveQuality.php';
            $perspective=DocumentPerspectiveQuality::measure($gray);$metrics['perspective_measurements']=$perspective;
            if($frame['boundary_candidate']===null&&$perspective['corners']!==null){
                $points=$perspective['corners'];$xs=array_column($points,0);$ys=array_column($points,1);$area=0;
                for($i=0;$i<4;$i++)$area+=$points[$i][0]*$points[($i+1)%4][1]-$points[($i+1)%4][0]*$points[$i][1];
                $frame['boundary_status']='perspective_candidate';$frame['boundary_candidate']=['left'=>min($xs),'top'=>min($ys),'right'=>max($xs),'bottom'=>max($ys),
                    'area_fraction'=>abs($area)/2,'minimum_margin_fraction'=>min(min($xs),min($ys),1-max($xs),1-max($ys))];
                $metrics['frame_measurements']=$frame;
            }
            if($perspective['status']==='unresolved')$hints[]='corners_unresolved';
            if($perspective['clipped_edges']!==[])$hints[]='clipped_edges';
            if(array_key_exists('perspective_rules',$p))$reasons=array_merge($reasons,DocumentPerspectiveQuality::violations($perspective,$p['perspective_rules']));
            if($frame['boundary_status']==='unresolved')$hints[]='boundary_unresolved';
            if(array_key_exists('frame_rules',$p)){
                // Evaluate aspect AFTER EXIF upright normalization semantics.
                $upright=$perspective['card_orientation']??$metrics['aspect_orientation'];
                if($orientation>=5)$upright=$upright==='landscape'?'portrait':'landscape';
                $reasons=array_merge($reasons,DocumentFrameQuality::violations($frame,$p['frame_rules'],$upright));
            }
            // Aspect is measured; actual card/text rotation and missing corners are unknown.
            return self::finish($out,$reasons,$hints,$metrics);
        }finally{if($sample)imagedestroy($sample);imagedestroy($image);}
    }
    private static function finish(array $out,array $reasons,array $hints,array $metrics):array
    {
        return $out+['decision'=>$reasons===[]?'measured_checks_pass':'retake_required','reasons'=>$reasons,
            'review_hints'=>$hints,'metrics'=>$metrics,'document_corners'=>'not_established',
            'text_orientation'=>'not_established','authenticity'=>'not_assessed'];
    }
}
