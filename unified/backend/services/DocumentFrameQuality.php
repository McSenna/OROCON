<?php
declare(strict_types=1);

/** Generic bounded measurements on the decoder's existing luminance sample.
 * Axis-aligned boundary CANDIDATES only, not genuine ID layout/corner proof.
 * Unknown/perspective cases remain unknown; never autocrop or invent confidence.
 */
final class DocumentFrameQuality
{
    public static function measure(array $gray):array
    {
        $h=count($gray);$w=$h?count($gray[0]):0;
        if($w<3||$h<3||$w>512||$h>512)throw new RuntimeException('INTAKE_FRAME_SAMPLE_INVALID');
        $rows=array_fill(0,$h,0);$cols=array_fill(0,$w,0);$edges=0;$bright=[];
        for($y=0;$y<$h;$y++){
            if(count($gray[$y])!==$w)throw new RuntimeException('INTAKE_FRAME_SAMPLE_INVALID');
            for($x=0;$x<$w;$x++){
                $v=$gray[$y][$x];if(!is_int($v)||$v<0||$v>255)throw new RuntimeException('INTAKE_FRAME_SAMPLE_INVALID');
                if($v>=250)$bright[$y*$w+$x]=true;
                if($y>0&&abs($v-$gray[$y-1][$x])>=35)$rows[$y]++;
                if($x>0&&abs($v-$gray[$y][$x-1])>=35)$cols[$x]++;
                if(($y>0&&abs($v-$gray[$y-1][$x])>=35)||($x>0&&abs($v-$gray[$y][$x-1])>=35))$edges++;
            }
        }
        // Require long coherent transitions on both axes. Text fragments alone
        // should not establish a boundary; skewed/perspective cards may be unknown.
        $ys=array_keys(array_filter($rows,fn($n)=>$n/$w>=.45));
        $xs=array_keys(array_filter($cols,fn($n)=>$n/$h>=.35));
        $box=null;
        if(count($xs)>=2&&count($ys)>=2){
            $l=min($xs);$r=max($xs);$t=min($ys);$b=max($ys);
            if($r-$l>=$w*.25&&$b-$t>=$h*.25){
                $box=['left'=>round($l/$w,5),'top'=>round($t/$h,5),'right'=>round($r/$w,5),'bottom'=>round($b/$h,5),
                    'area_fraction'=>round(($r-$l)*($b-$t)/($w*$h),5),
                    'minimum_margin_fraction'=>round(min($l/$w,$t/$h,($w-1-$r)/$w,($h-1-$b)/$h),5)];
            }
        }
        // Largest connected clipped-highlight area is measurable. White card
        // backgrounds also clip: this is NOT a validated glare classifier.
        $largest=0;
        for($first=0;$first<$w*$h;$first++){
            if(!isset($bright[$first]))continue;
            unset($bright[$first]);$queue=[$first];$head=0;$size=0;
            while($head<count($queue)){
                $i=$queue[$head++];$size++;$x=$i%$w;$y=intdiv($i,$w);
                foreach([[$x-1,$y],[$x+1,$y],[$x,$y-1],[$x,$y+1]]as[$nx,$ny]){
                    if($nx<0||$nx>=$w||$ny<0||$ny>=$h)continue;$j=$ny*$w+$nx;
                    if(isset($bright[$j])){unset($bright[$j]);$queue[]=$j;}
                }
            }
            $largest=max($largest,$size);
        }
        return ['algorithm'=>'bounded-axis-edge-components.v1','boundary_status'=>$box===null?'unresolved':'axis_aligned_candidate',
            'boundary_candidate'=>$box,'largest_clipped_component_fraction'=>round($largest/($w*$h),5),
            'edge_density'=>round($edges/($w*$h),5),'perspective_corners'=>'not_established',
            'text_readability'=>'requires_actual_ocr','text_orientation'=>'not_established'];
    }
    public static function rules(array $r):array
    {
        if(array_keys($r)!==['require_boundary','min_margin_fraction','min_area_fraction','max_clipped_component_fraction','min_edge_density','orientation']
            ||!is_bool($r['require_boundary'])||!in_array($r['orientation'],['any','landscape','portrait'],true))throw new RuntimeException('INTAKE_FRAME_POLICY_REQUIRED');
        foreach(['min_margin_fraction'=>[0,.2],'min_area_fraction'=>[.01,.95],
            'max_clipped_component_fraction'=>[.01,1],'min_edge_density'=>[0,1]]as $key=>[$min,$max])
            if((!is_int($r[$key])&&!is_float($r[$key]))||!is_finite((float)$r[$key])||$r[$key]<$min||$r[$key]>$max)
                throw new RuntimeException('INTAKE_FRAME_POLICY_REQUIRED');
        return $r;
    }
    public static function violations(array $report,array $rules,string $orientation):array
    {
        $p=self::rules($rules);$reasons=[];$b=$report['boundary_candidate'];
        if($p['require_boundary']&&$b===null)$reasons[]='boundary_unresolved';
        if($b!==null&&($b['minimum_margin_fraction']<$p['min_margin_fraction']||$b['area_fraction']<$p['min_area_fraction']))$reasons[]='framing_margin';
        if($report['largest_clipped_component_fraction']>$p['max_clipped_component_fraction'])$reasons[]='clipped_highlight';
        if($report['edge_density']<$p['min_edge_density'])$reasons[]='readability_uncertain';
        if($p['orientation']!=='any'&&$p['orientation']!==$orientation)$reasons[]='profile_orientation';
        return $reasons;
    }
}
