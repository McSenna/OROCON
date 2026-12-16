<?php
declare(strict_types=1);
require_once __DIR__.'/LocalAiJobGuard.php';
require_once __DIR__.'/../OroBotConversation.php';
require_once __DIR__.'/../ServiceAssistant.php';

/** Fixed loopback Ollama transport. No arbitrary URL/model or cloud dispatch. */
final class LocalQwenProvider
{
    public const URL='http://127.0.0.1:11434/api/chat';
    public const TAGS_URL='http://127.0.0.1:11434/api/tags';
    public const MODEL='qwen3:0.6b';
    public function __construct(private readonly LocalAiJobGuard $guard,
        private readonly bool $enabled=false,private readonly ?Closure $transport=null,private readonly ?string $modelDigest=null){}
    public function __invoke(array $public):array
    {
        if(!$this->enabled)throw new RuntimeException('LOCAL_OROBOT_DISABLED');
        if(!is_string($this->modelDigest)||!preg_match('/^[a-f0-9]{64}$/D',$this->modelDigest))throw new RuntimeException('LOCAL_OROBOT_MODEL_PIN_REQUIRED');
        if(array_keys($public)!==['request','facts']||array_keys($public['request']??[])!==['topics','intent','language']
            ||!in_array($public['request']['language'],['english','filipino','mixed_english_filipino','bicolano'],true)
            ||!in_array($public['request']['intent'],['workflow','requirements','current_fees','navigation'],true)
            ||!is_array($public['request']['topics'])||!array_is_list($public['request']['topics'])
            ||!is_array($public['facts'])||!array_is_list($public['facts'])||count($public['facts'])<1||count($public['facts'])>7)
            throw new RuntimeException('LOCAL_OROBOT_PUBLIC_INPUT_REQUIRED');
        foreach($public['request']['topics']as $t)if(!in_array($t,array_merge(array_keys(DocumentRequestCatalog::services()),OroBotConversation::TOPICS),true))throw new RuntimeException('LOCAL_OROBOT_TOPIC');
        foreach($public['facts']as $f)if(!is_array($f)||array_keys($f)!==['topic','text','reference']||!is_string($f['text'])||!is_string($f['reference'])||!in_array($f['topic'],$public['request']['topics'],true))throw new RuntimeException('LOCAL_OROBOT_FACT');
        $input=json_encode($public,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        // Conservative short-context byte bound; not a token-count guarantee.
        // Reject, never truncate facts/fees/policy to fit the small experiment.
        if(strlen($input)>4000)throw new RuntimeException('LOCAL_OROBOT_CONTEXT_BOUND');
        $body=json_encode(['model'=>self::MODEL,'stream'=>false,'think'=>false,'format'=>'json','keep_alive'=>0,
            'messages'=>[['role'=>'system','content'=>'You are OroBot. Explain ONLY the supplied public facts in the requested language (bicolano means Central Bikol). Do not invent policies, prices, hours, contacts or completed transactions. Do not use tools. Reply only compact JSON with explanation and nonempty source_indexes. If uncertain use the supplied facts.'],['role'=>'user','content'=>$input]],
            'options'=>['num_ctx'=>2048,'num_predict'=>256,'temperature'=>0.7,'top_p'=>0.8]],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        return $this->guard->run(1536,function()use($body):array{
            // Pin the locally installed model manifest, not merely a mutable tag.
            // No pull/download endpoint is called. Runner/model directory must also
            // be administrator-controlled to prevent replacement during inference.
            $tags=$this->transport===null?self::http(null):($this->transport)(self::TAGS_URL,null);
            if(!is_string($tags)||strlen($tags)>16384)throw new RuntimeException('LOCAL_OROBOT_MODEL_PIN_REQUIRED');
            $list=json_decode($tags,true,8,JSON_THROW_ON_ERROR)['models']??null;$matches=[];
            if(!is_array($list)||count($list)>100)throw new RuntimeException('LOCAL_OROBOT_MODEL_PIN_REQUIRED');
            foreach($list as $m)if(is_array($m)&&($m['name']??null)===self::MODEL)$matches[]=$m;
            if(count($matches)!==1||!hash_equals($this->modelDigest,$matches[0]['digest']??''))throw new RuntimeException('LOCAL_OROBOT_MODEL_PIN_REQUIRED');
            $raw=$this->transport===null?self::http($body):($this->transport)(self::URL,$body);
            if(!is_string($raw)||strlen($raw)>16384)throw new RuntimeException('LOCAL_OROBOT_RESPONSE_BOUND');
            $r=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
            if(($r['model']??null)!==self::MODEL||($r['done']??null)!==true||($r['done_reason']??null)!=='stop'
                ||($r['message']['role']??null)!=='assistant'||!is_string($r['message']['content']??null))throw new RuntimeException('LOCAL_OROBOT_INCOMPLETE');
            $text=$r['message']['content'];if(strlen($text)>5000)throw new RuntimeException('LOCAL_OROBOT_OUTPUT_BOUND');
            $v=json_decode($text,true,6,JSON_THROW_ON_ERROR);
            if(!is_array($v)||array_keys($v)!==['explanation','source_indexes']||json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)!==$text)throw new RuntimeException('LOCAL_OROBOT_OUTPUT_SCHEMA');
            return $v; // Existing OroBotConversation verifies prose/index/numeric constraints.
        });
    }
    private static function http(?string $body):string
    {
        if(!function_exists('curl_init'))throw new RuntimeException('LOCAL_OROBOT_CURL_REQUIRED');
        $c=curl_init($body===null?self::TAGS_URL:self::URL);$out='';
        try{
            curl_setopt_array($c,[CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
                CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP,
                CURLOPT_CONNECTTIMEOUT=>1,CURLOPT_TIMEOUT=>12,CURLOPT_WRITEFUNCTION=>static function($c,string $s)use(&$out):int{if(strlen($out)+strlen($s)>16384)return 0;$out.=$s;return strlen($s);}]);
            if($body!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body]);
            if(curl_exec($c)===false||curl_getinfo($c,CURLINFO_RESPONSE_CODE)!==200)throw new RuntimeException('LOCAL_OROBOT_UNAVAILABLE');
            return $out;
        }finally{curl_close($c);}
    }
}

/** Additive local composition: existing facts, reply validation and guide fallback.
 * No change to the preserved AWS adapter. No raw question crosses the model port. */
final class LocalOroBot
{
    public function __construct(private readonly ?Closure $provider=null,private readonly ?Closure $requirements=null,
        private readonly ?Closure $schedule=null,private readonly array $entries=[],private readonly array $sourceHosts=[]){}
    public function chat(string $question,callable $feeLookup,?string $context=null):array
    {
        $r=OroBotConversation::request($question,$context);
        if(preg_match('/\b(?:marhay|hain|pira|dakol|tabang|nin|kan|duman|aldaw)\b/iu',$question)){
            $r['language']='bicolano';if(preg_match('/\bpira\b/iu',$question))$r['intent']='current_fees';
            if($r['topics']===[]&&preg_match('/\b(?:iskedyul|tipan)\b/iu',$question))$r['topics']=['appointments'];
        }
        if($r['sensitive'])return OroBotConversation::reply($r,[],null);
        $facts=OroBotConversation::facts($r,$feeLookup,$this->requirements,$this->schedule);
        // Same approved-corpus validator as the existing assistant; no second KB.
        foreach(array_slice(array_values(array_filter($this->entries,static fn($e)=>is_array($e)
            &&($e['workflow_contract']??null)==='oroconnect-public-workflows.20261205'
            &&in_array($e['service']??null,$r['topics'],true))),0,3)as $e){
            $topic=$e['service'];if(!in_array($topic,array_merge(array_keys(DocumentRequestCatalog::services()),['registration','barangay_services']),true))continue;
            $guide=(new ServiceAssistant([$e],null,null,$this->sourceHosts))->answer('requirements',$feeLookup,$topic);
            if($guide['mode']==='approved_guide')foreach(array_slice($guide['sources'],0,1)as $s)$facts[]=['topic'=>$topic,'text'=>$guide['answer'],'reference'=>$s['reference'],'version'=>$s['version'],'sha256'=>$s['sha256'],'actions'=>[]];
        }
        return OroBotConversation::reply($r,$facts,$this->provider);
    }
}
