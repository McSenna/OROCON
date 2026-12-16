<?php
declare(strict_types=1);

/** Parse a literal legacy configuration without require/eval or file/network access.
 * Caller must verify the source file's custody and reviewed SHA before passing bytes.
 * Never log/print the returned credentials. No executable entry point is provided.
 */
final class PreservedMailConfiguration
{
    private const KEYS=['OROCONNECT_SMTP_HOST','OROCONNECT_SMTP_PORT','OROCONNECT_SMTP_USERNAME',
        'OROCONNECT_SMTP_PASSWORD','OROCONNECT_SMTP_FROM_EMAIL','OROCONNECT_SMTP_FROM_NAME'];

    public static function extract(string $raw):array
    {
        if(strlen($raw)>65536||str_contains($raw,"\0"))throw new RuntimeException('PRESERVED_MAIL_LITERAL_SOURCE_REQUIRED');
        $tokens=[];
        try{$parsed=token_get_all($raw,TOKEN_PARSE);}catch(Throwable){throw new RuntimeException('PRESERVED_MAIL_LITERAL_SOURCE_REQUIRED');}
        foreach($parsed as $token){
            if(is_array($token)&&in_array($token[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))continue;
            $tokens[]=$token;
        }
        $i=0;
        $accept=static function(int|string $kind)use(&$tokens,&$i):bool{
            $t=$tokens[$i]??null;$ok=is_int($kind)?is_array($t)&&$t[0]===$kind:$t===$kind;
            if($ok)++$i;return $ok;
        };
        $need=static function(int|string $kind)use($accept):void{if(!$accept($kind))throw new RuntimeException('PRESERVED_MAIL_LITERAL_SOURCE_REQUIRED');};
        $need(T_OPEN_TAG);
        if($accept(T_DECLARE)){
            $need('(');$t=$tokens[$i++]??null;
            if(!is_array($t)||$t[0]!==T_STRING||$t[1]!=='strict_types')throw new RuntimeException('PRESERVED_MAIL_LITERAL_SOURCE_REQUIRED');
            $need('=');$t=$tokens[$i++]??null;
            if(!is_array($t)||$t[0]!==T_LNUMBER||$t[1]!=='1')throw new RuntimeException('PRESERVED_MAIL_LITERAL_SOURCE_REQUIRED');
            $need(')');$need(';');
        }
        $need(T_RETURN);$array=$accept(T_ARRAY);$need($array?'(':'[');$close=$array?')':']';$values=[];
        if(!$accept($close))while(true){
            $t=$tokens[$i++]??null;
            if(!is_array($t)||$t[0]!==T_CONSTANT_ENCAPSED_STRING)throw new RuntimeException('PRESERVED_MAIL_LITERAL_SOURCE_REQUIRED');
            $key=self::literal($t[1]);
            if(!preg_match('/^OROCONNECT_[A-Z0-9_]{1,80}$/D',$key)||array_key_exists($key,$values))throw new RuntimeException('PRESERVED_MAIL_LITERAL_KEYS_REQUIRED');
            $need(T_DOUBLE_ARROW);$t=$tokens[$i++]??null;
            if(!is_array($t)||!in_array($t[0],[T_CONSTANT_ENCAPSED_STRING,T_LNUMBER],true))throw new RuntimeException('PRESERVED_MAIL_LITERAL_VALUE_REQUIRED');
            $values[$key]=$t[0]===T_CONSTANT_ENCAPSED_STRING?self::literal($t[1]):$t[1];
            if($accept($close))break;
            $need(',');if($accept($close))break;
        }
        $need(';');$accept(T_CLOSE_TAG);
        if($i!==count($tokens))throw new RuntimeException('PRESERVED_MAIL_NO_EXECUTABLE_SUFFIX_REQUIRED');
        $out=[];
        foreach(self::KEYS as $key){
            $v=$values[$key]??null;
            if(!is_string($v)||trim($v)===''||strlen($v)>1024||preg_match('/[\x00-\x1f\x7f]/',$v))throw new RuntimeException('PRESERVED_MAIL_REQUIRED_FIELDS_UNAVAILABLE');
            $out[$key]=$v;
        }
        if($out['OROCONNECT_SMTP_HOST']!=='smtp.gmail.com'||$out['OROCONNECT_SMTP_PORT']!=='587'
            ||!filter_var($out['OROCONNECT_SMTP_FROM_EMAIL'],FILTER_VALIDATE_EMAIL))throw new RuntimeException('PRESERVED_GMAIL_BINDING_REQUIRED');
        return $out; // Other literal fields (including SMS) stay in the preserved source only.
    }

    private static function literal(string $token):string
    {
        $quote=$token[0];$body=substr($token,1,-1);$out='';
        for($i=0;$i<strlen($body);++$i){
            $c=$body[$i];
            if($quote==='"'&&$c==='$')throw new RuntimeException('PRESERVED_MAIL_INTERPOLATION_REFUSED');
            if($c!=='\\'){$out.=$c;continue;}
            $next=$body[++$i]??null;
            if($next===null)throw new RuntimeException('PRESERVED_MAIL_LITERAL_SOURCE_REQUIRED');
            if($quote==="'")$out.=in_array($next,["'",'\\'],true)?$next:'\\'.$next;
            elseif(in_array($next,['"','\\','$'],true))$out.=$next;
            else throw new RuntimeException('PRESERVED_MAIL_ESCAPE_REVIEW_REQUIRED');
        }
        return $out;
    }
}
