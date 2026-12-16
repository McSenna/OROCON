<?php
declare(strict_types=1);
/** Bounded silhouette/convex-hull geometry. Candidate shape, never ID authenticity.
 * Contrast/area/edge support parameters are generic heuristics, not calibrated
 * card acceptance thresholds. Low contrast/clutter/ambiguous silhouettes abstain.
 */
final class DocumentPerspectiveQuality
{
    public static function measure(array $g):array
    {
        $h=count($g);$w=$h?count($g[0]):0;if($h<3||$w<3||$h>512||$w>512)throw new RuntimeException('INTAKE_FRAME_SAMPLE_INVALID');
        $border=[];
        foreach($g as $y=>$row){if(count($row)!==$w)throw new RuntimeException('INTAKE_FRAME_SAMPLE_INVALID');foreach($row as $x=>$v){
            if(!is_int($v)||$v<0||$v>255)throw new RuntimeException('INTAKE_FRAME_SAMPLE_INVALID');
            if($x===0||$y===0||$x===$w-1||$y===$h-1)$border[]=$v;
        }}
        sort($border);$bg=$border[intdiv(count($border),2)];$mask=[];
        for($y=0;$y<$h;$y++)for($x=0;$x<$w;$x++)if(abs($g[$y][$x]-$bg)>=35)$mask[$y*$w+$x]=true;
        $best=[];$bestSize=0;$second=0;$touch=[];
        for($seed=0;$seed<$w*$h;$seed++){
            if(!isset($mask[$seed]))continue;$q=[$seed];unset($mask[$seed]);$bounds=[];$size=0;$sides=[];
            for($i=0;$i<count($q);$i++){$p=$q[$i];$x=$p%$w;$y=intdiv($p,$w);$size++;
                if(!isset($bounds[$y]))$bounds[$y]=[$x,$x];else{$bounds[$y][0]=min($x,$bounds[$y][0]);$bounds[$y][1]=max($x,$bounds[$y][1]);}
                if($x<=1)$sides['left']=true;if($x>=$w-2)$sides['right']=true;if($y<=1)$sides['top']=true;if($y>=$h-2)$sides['bottom']=true;
                foreach([[$x-1,$y],[$x+1,$y],[$x,$y-1],[$x,$y+1]]as[$a,$b])if($a>=0&&$a<$w&&$b>=0&&$b<$h){$j=$b*$w+$a;if(isset($mask[$j])){unset($mask[$j]);$q[]=$j;}}
            }
            if($size>$bestSize){$second=$bestSize;$bestSize=$size;$best=$bounds;$touch=array_keys($sides);}else $second=max($second,$size);
        }
        $unknown=['algorithm'=>'silhouette-hull-edge-support.v1','status'=>'unresolved','corners'=>null,'clipped_edges'=>$touch,
            'perspective_ratio'=>null,'minimum_angle_degrees'=>null,'edge_support'=>null,'skew_degrees'=>null,
            'card_orientation'=>null,'glare_classification'=>'not_established','authenticity'=>'not_assessed'];
        if($bestSize<$w*$h*.10||$second>$bestSize*.45)return $unknown;
        // At most two silhouette extrema per scanline bound convex-hull work.
        $points=[];foreach($best as $y=>[$l,$r]){$points[]=[$l,$y];$points[]=[$r,$y];}
        usort($points,fn($a,$b)=>($a[0]<=>$b[0])?:($a[1]<=>$b[1]));$lower=[];$upper=[];
        foreach($points as $p){while(count($lower)>=2&&self::cross($lower[count($lower)-2],end($lower),$p)<=0)array_pop($lower);$lower[]=$p;}
        foreach(array_reverse($points)as $p){while(count($upper)>=2&&self::cross($upper[count($upper)-2],end($upper),$p)<=0)array_pop($upper);$upper[]=$p;}
        array_pop($lower);array_pop($upper);$hull=array_merge($lower,$upper);$originalArea=self::area($hull);
        while(count($hull)>4){$small=INF;$at=0;$n=count($hull);for($i=0;$i<$n;$i++){$a=abs(self::cross($hull[($i+$n-1)%$n],$hull[$i],$hull[($i+1)%$n]));if($a<$small){$small=$a;$at=$i;}}array_splice($hull,$at,1);}
        if(count($hull)!==4||$originalArea<=0||self::area($hull)/$originalArea<.90)return $unknown; // circles/clutter abstain
        $length=[];$angles=[];$support=[];
        for($i=0;$i<4;$i++){$a=$hull[$i];$b=$hull[($i+1)%4];$c=$hull[($i+3)%4];$dx=$b[0]-$a[0];$dy=$b[1]-$a[1];$len=hypot($dx,$dy);
            if($len<min($w,$h)*.15)return $unknown;$length[]=$len;
            $cos=(($b[0]-$a[0])*($c[0]-$a[0])+($b[1]-$a[1])*($c[1]-$a[1]))/($len*hypot($c[0]-$a[0],$c[1]-$a[1]));$angles[]=rad2deg(acos(max(-1,min(1,$cos))));
            $good=0;$tested=0;for($s=2;$s<30;$s++){$t=$s/32;$x=$a[0]+$dx*$t;$y=$a[1]+$dy*$t;$nx=-$dy/$len*3;$ny=$dx/$len*3;
                $x1=(int)round($x+$nx);$y1=(int)round($y+$ny);$x2=(int)round($x-$nx);$y2=(int)round($y-$ny);
                if($x1<0||$x1>=$w||$y1<0||$y1>=$h||$x2<0||$x2>=$w||$y2<0||$y2>=$h)continue;$tested++;if(abs($g[$y1][$x1]-$g[$y2][$x2])>=25)$good++;
            }$support[]=$tested?$good/$tested:0;
        }
        if(min($angles)<25||max($angles)>155||($touch===[]&&min($support)<.5))return $unknown;
        $long=array_search(max($length),$length,true);$a=$hull[$long];$b=$hull[($long+1)%4];$angle=rad2deg(atan2($b[1]-$a[1],$b[0]-$a[0]));while($angle>45)$angle-=90;while($angle< -45)$angle+=90;
        return array_replace($unknown,['status'=>$touch===[]?'four_corner_candidate':'clipped_candidate',
            'corners'=>array_map(fn($p)=>[round($p[0]/$w,5),round($p[1]/$h,5)],$hull),
            'perspective_ratio'=>round(max($length[0]/$length[2],$length[2]/$length[0],$length[1]/$length[3],$length[3]/$length[1]),4),
            'card_orientation'=>(max(array_column($hull,0))-min(array_column($hull,0)))>=(max(array_column($hull,1))-min(array_column($hull,1)))?'landscape':'portrait',
            'minimum_angle_degrees'=>round(min($angles),2),'edge_support'=>round(min($support),4),'skew_degrees'=>round($angle,2)]);
    }
    private static function cross(array $a,array $b,array $c):float{return (float)(($b[0]-$a[0])*($c[1]-$a[1])-($b[1]-$a[1])*($c[0]-$a[0]));}
    private static function area(array $p):float{$v=0;$n=count($p);for($i=0;$i<$n;$i++)$v+=$p[$i][0]*$p[($i+1)%$n][1]-$p[($i+1)%$n][0]*$p[$i][1];return abs($v)/2;}
    public static function policy(array $p):void
    {
        if(array_keys($p)!==['require_four_corners','reject_clipped_edges','max_perspective_ratio','min_corner_angle','max_skew_degrees']
            ||!is_bool($p['require_four_corners'])||!is_bool($p['reject_clipped_edges']))throw new RuntimeException('INTAKE_PERSPECTIVE_POLICY_REQUIRED');
        foreach(['max_perspective_ratio'=>[1,10],'min_corner_angle'=>[1,90],'max_skew_degrees'=>[0,45]]as $k=>[$lo,$hi])
            if((!is_int($p[$k])&&!is_float($p[$k]))||!is_finite((float)$p[$k])||$p[$k]<$lo||$p[$k]>$hi)throw new RuntimeException('INTAKE_PERSPECTIVE_POLICY_REQUIRED');
    }
    public static function violations(array $v,array $p):array
    {
        self::policy($p);$out=[];
        if($p['require_four_corners']&&$v['status']!=='four_corner_candidate')$out[]='corners_unresolved';
        if($p['reject_clipped_edges']&&$v['clipped_edges']!==[])$out[]='clipped_edges';
        if($v['perspective_ratio']!==null&&($v['perspective_ratio']>$p['max_perspective_ratio']||$v['minimum_angle_degrees']<$p['min_corner_angle']))$out[]='perspective_distortion';
        if($v['skew_degrees']!==null&&abs($v['skew_degrees'])>$p['max_skew_degrees'])$out[]='document_skew';return $out;
    }
}
