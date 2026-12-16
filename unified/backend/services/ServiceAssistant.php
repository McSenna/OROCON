<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentRequestCatalog.php';
require_once __DIR__.'/DocumentWorkflowException.php';
require_once __DIR__.'/OroBotConversation.php';

/** Approved content only. No database credentials, resident records or arbitrary
 * URLs reach a model. The safe guide works without pretending to be generative AI.
 */
final class ServiceAssistant
{
    /** $entries are loaded by trusted composition from an accepted content artifact. */
    public function __construct(private readonly array $entries=[],private readonly ?Closure $provider=null,private readonly ?Closure $requirementsLookup=null,private readonly array $sourceHosts=[],private readonly ?Closure $conversationProvider=null,private readonly ?Closure $scheduleLookup=null) {}
    public function chat(string $question,callable $feeLookup,?string $contextService=null):array
    {
        $request=OroBotConversation::request($question,$contextService);
        if($request['sensitive'])return OroBotConversation::reply($request,[],null);
        $facts=OroBotConversation::facts($request,$feeLookup,$this->requirementsLookup,$this->scheduleLookup);
        // Reuse the reviewed corpus validator/retrieval with all provider dispatch disabled.
        // Built-in workflow facts take precedence over outdated corpus workflow descriptions.
        $public=array_values(array_filter($this->entries,static fn($e)=>is_array($e)&&($e['workflow_contract']??null)==='oroconnect-public-workflows.20261205'&&in_array($e['service']??null,$request['topics'],true)));
        foreach(array_slice($public,0,3)as $entry){
            $topic=$entry['service'];if(!in_array($topic,array_merge(array_keys(DocumentRequestCatalog::services()),['registration','barangay_services']),true))continue;
            $guide=(new self([$entry],null,null,$this->sourceHosts))->answer('requirements',$feeLookup,$topic);
            if($guide['mode']==='approved_guide')foreach(array_slice($guide['sources'],0,1)as $source)$facts[]=['topic'=>$topic,'text'=>$guide['answer'],'reference'=>$source['reference'],'version'=>$source['version'],'sha256'=>$source['sha256'],'actions'=>[]];
        }
        return OroBotConversation::reply($request,$facts,$this->conversationProvider);
    }
    private function sourceUrl(mixed $url):?string
    {
        if(!is_string($url)||strlen($url)>500||preg_match('/[\x00-\x20]/',$url))return null;
        $p=parse_url($url);
        if(!$p||($p['scheme']??null)!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['port'])||isset($p['query'])
            ||!in_array(strtolower($p['host']??''),$this->sourceHosts,true))return null;
        return $url;
    }
    public function answer(string $question,callable $feeLookup,?string $contextService=null): array
    {
        if(preg_match('//u',$question)!==1||preg_match_all('/./us',$question)>500||trim($question)==='')throw new DocumentWorkflowException('Ask a service question of 1–500 Unicode characters.');
        if (count($this->entries)>100) throw new DocumentWorkflowException('Approved service guidance is unavailable.',503);
        $topics=array_merge(array_keys(DocumentRequestCatalog::services()),['registration','barangay_services']);
        if($contextService!==null&&!in_array($contextService,$topics,true))throw new DocumentWorkflowException('Invalid guidance context.');
        $matches=[];$contextMatches=[];
        foreach($this->entries as $entry) {
            if(!is_array($entry)||($entry['approved']??null)!==true
                ||!is_string($entry['version']??null)||!preg_match('/^[A-Za-z0-9._-]{1,80}$/D',$entry['version'])
                ||!is_string($entry['text']??null)||strlen($entry['text'])>4000||trim($entry['text'])===''||preg_match('//u',$entry['text'])!==1
                ||!is_string($entry['service']??null)||(!array_key_exists($entry['service'],DocumentRequestCatalog::services())&&!in_array($entry['service'],['registration','barangay_services'],true))
                ||(isset($entry['expires_at'])&&(!is_int($entry['expires_at'])||$entry['expires_at']<=time()))
                ||!is_string($entry['source_ref']??null)||!preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/D',$entry['source_ref'])
                ||!is_array($entry['keywords']??null)||!array_is_list($entry['keywords'])||count($entry['keywords'])>20
                ||($entry['sha256']??null)!==hash('sha256',$entry['text']))continue;
            if($contextService===$entry['service'])$contextMatches[]=$entry;
            foreach($entry['keywords']as $word)if(is_string($word)&&strlen($word)>1&&strlen($word)<=80&&preg_match('//u',$word)===1&&stripos($question,$word)!==false){$matches[]=$entry;break;}
        }
        if($matches===[]&&preg_match('/\b(fees?|cost|how much|requirements?|documents? needed|what (?:do i|is) need)\b/iu',$question))$matches=$contextMatches;
        if($matches===[])return ['mode'=>'guide_unavailable','answer'=>'No approved guidance matches this question. Contact the barangay office for a confirmed answer.','sources'=>[],'provider_used'=>false,'context_service'=>null];
        $matches=array_slice($matches,0,3);$facts=[];
        $intent=preg_match('/\b(fees?|cost|how much)\b/iu',$question)?'current_fee':(preg_match('/\b(requirements?|needed|need)\b/iu',$question)?'requirements':'service_guidance');
        foreach($matches as $e){$document=array_key_exists($e['service'],DocumentRequestCatalog::services());$fee=$document?$feeLookup($e['service']):null;$facts[]=['service'=>$e['service'],'text'=>$e['text'],
            'version'=>$e['version'],'source_ref'=>$e['source_ref'],'sha256'=>$e['sha256'],
            'fee'=>!$document?null:($fee===null?['state'=>'unconfigured','amount_centavos'=>null,'currency'=>'PHP']:['state'=>'configured','amount_centavos'=>$fee['amount_centavos'],'currency'=>'PHP']),
            'requirements'=>$document&&$this->requirementsLookup!==null?($this->requirementsLookup)($e['service']):null,'source_url'=>$this->sourceUrl($e['source_url']??null),'request_kind'=>$intent];}
        $used=false;$extractive=false;
        // A provider can select approved sentences only, not invent policy text.
        // Question is deliberately NOT forwarded (may contain PII/prompt injection).
        if($this->provider!==null){try{$selection=($this->provider)($facts);
            if(is_array($selection)&&array_keys($selection)===['answer_passages']&&is_array($selection['answer_passages'])&&array_is_list($selection['answer_passages'])
                &&count($selection['answer_passages'])>0&&count($selection['answer_passages'])<=3){
                $selected=[];
                foreach($selection['answer_passages']as $quote){
                    if(!is_array($quote)||array_keys($quote)!==['source_index','text']||!is_int($quote['source_index'])||!isset($facts[$quote['source_index']])
                        ||!is_string($quote['text'])||trim($quote['text'])===''||strlen($quote['text'])>4000
                        ||!in_array($quote['text'],preg_split('/\r?\n\r?\n/',$facts[$quote['source_index']]['text']),true))throw new RuntimeException('UNGROUNDED_ANSWER');
                    // Complete approved paragraphs only; no phrase-level edits,
                    // invented policy/fee or arbitrary model prose can be displayed.
                    $selected[] = array_replace($facts[$quote['source_index']],['text'=>$quote['text']]);
                }
                $facts=$selected;$used=true;$extractive=true;
            }
            if(is_array($selection)&&isset($selection['source_indexes'])&&is_array($selection['source_indexes'])){
                $indexes=array_values(array_unique($selection['source_indexes'],SORT_REGULAR));
                if($indexes!==[]&&count($indexes)<=count($facts)&&array_reduce($indexes,fn($ok,$i)=>$ok&&is_int($i)&&isset($facts[$i]),true)){
                    $facts=array_map(fn($i)=>$facts[$i],$indexes);$used=true;
                }
            }
        }catch(Throwable){/* Truthful guide fallback, no provider response text disclosed. */}}
        $parts=[];$citations=[];foreach($facts as $f){$amount=$f['fee']['amount_centavos']??null;
            $text=$f['text'].($f['fee']===null?'':' Fee: '.($amount===null?'not configured; ask the office.':'PHP '.number_format($amount/100,2,'.','').'.'));
            $req=$f['requirements'];
            if(is_array($req)){
                $labels=array_column($req['supporting_requirements']??[],'label');
                $text.=' Required registration fields: '.implode(', ',$req['required_resident_fields']??[]).'. Supporting requirements: '.($labels===[]?'none listed by this policy':implode('; ',$labels)).'.';
                $citations[]=['reference'=>'document-service-policy','version'=>$req['version'],'sha256'=>$req['sha256']];
            }elseif($f['fee']!==null&&$this->requirementsLookup!==null)$text.=' Approved supporting requirements are not configured; ask the office.';
            $parts[]=$text;$citation=['reference'=>$f['source_ref'],'version'=>$f['version'],'sha256'=>$f['sha256']];
            if($f['source_url']!==null)$citation['url']=$f['source_url'];$citations[]=$citation;
        }
        $services=array_unique(array_column($facts,'service'));
        return ['mode'=>$extractive?'provider_extractive_approved_answer':($used?'provider_selected_approved_guide':'approved_guide'),'answer'=>implode("\n\n",$parts),
            'sources'=>$citations,'context_service'=>count($services)===1?array_values($services)[0]:null,'provider_used'=>$used];
    }
}
