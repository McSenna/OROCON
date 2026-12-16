<?php
declare(strict_types=1);

/** Compare installed business-rule code without executing it or revealing literals. */
final class DocumentSourceFingerprint
{
    public static function inspect(string $source):array
    {
        if(strlen($source)>524288)throw new RuntimeException('DOCUMENT_SOURCE_SIZE_STOP');
        $tokens=[];
        foreach(token_get_all($source,TOKEN_PARSE)as $token){
            if(is_array($token)){
                if(in_array($token[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))continue;
                $name=token_name($token[0]);$value=$token[1];
                if($token[0]===T_OPEN_TAG)$value='<?php';
                elseif($token[0]===T_CLOSE_TAG)$value='?>';
                $tokens[]=[$name,$value];
            }else $tokens[]=['character',$token];
        }
        $hash=static fn(array $v):string=>hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
        $functions=[];
        for($i=0;$i<count($tokens);++$i){
            if($tokens[$i][0]!=='T_FUNCTION')continue;
            $next=$i+1;
            if(($tokens[$next][1]??null)==='&')++$next;
            if(($tokens[$next][0]??null)!=='T_STRING')continue; // Anonymous closures have no public method name.
            $name=$tokens[$next][1];$body=null;$end=null;$depth=0;
            for($j=$next+1;$j<count($tokens);++$j){
                if($tokens[$j]===['character',';']&&$body===null){$end=$j;break;}
                $open=$tokens[$j]===['character','{']||in_array($tokens[$j][0],['T_CURLY_OPEN','T_DOLLAR_OPEN_CURLY_BRACES'],true);
                if($open){$body??=$j;++$depth;}
                elseif($tokens[$j]===['character','}']&&$body!==null&&--$depth===0){$end=$j;break;}
            }
            if($end===null||isset($functions[$name]))throw new RuntimeException('DOCUMENT_FUNCTION_BOUNDARY_STOP');
            $functions[$name]=$hash(array_slice($tokens,$i,$end-$i+1));
        }
        ksort($functions);
        return ['source_sha256'=>hash('sha256',$source),'normalized_tokens_sha256'=>$hash($tokens),
            'named_function_sha256'=>$functions,'source_executed'=>false,'literal_values_printed'=>false];
    }
}
