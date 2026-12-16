<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentRequestCatalog.php';
require_once __DIR__.'/DocumentWorkflowException.php';

/** Public guidance only. No resident records, raw messages or chat history enter the model. */
final class OroBotConversation
{
    public const TOPICS=['registration','appointments','complaints','receipts','navigation','barangay_services'];
    public const ACTIONS=['documents','appointment','requests','receipts','profile','complaint'];
    public static function request(string $question,?string $context):array
    {
        if(preg_match('//u',$question)!==1||mb_strlen($question,'UTF-8')>500||trim($question)===''||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$question))throw new DocumentWorkflowException('Ask a general service question of 1–500 Unicode characters.');
        if($context!==null&&!in_array($context,array_merge(array_keys(DocumentRequestCatalog::services()),self::TOPICS),true))throw new DocumentWorkflowException('Invalid guidance context.');
        // Refuse rather than redact partially: no sensitive values need reach a model.
        $private=preg_match('/@|https?:|\b(?:\d[ .-]?){6,}\b|\b(?:token|cookie|authorization|bearer|api[ _-]?key|id[ _-]?number|my name is|ako si|pangalan ko|my address|address ko)\b|\b(?:password|passcode|otp)\s*[:=]|\b(?:sk|AKIA)[-_A-Za-z0-9]{12,}/iu',$question)===1;
        $q=mb_strtolower($question,'UTF-8');
        $aliases=[
            'Barangay Business Clearance'=>['business','negosyo','business clearance'],
            'Barangay Certification'=>['certification','sertipikasyon','certificate','certfication'],
            'Certificate of Indigency'=>['indigency','indigent','indigensi'],
            'registration'=>['register','registration','rehistro','magrehistro','signup','ocr','kyc','national id','postal id','driver','face','mukha','otp','password'],
            'appointments'=>['appointment','schedule','scheduling','iskedyul','booking','book','oras','slot'],
            'complaints'=>['complaint','reklamo','ireklamo'],
            'receipts'=>['receipt','resibo','payment','bayad','gcash','pay online','pay upon','pickup'],
            'navigation'=>['navigate','navigation','saan makikita','where can i find','profile','pindutin'],
            'barangay_services'=>['barangay','contact','office','opisina','hours','tawag'],
        ];
        $topics=[];$words=preg_split('/[^\p{L}\p{N}]+/u',$q,-1,PREG_SPLIT_NO_EMPTY);
        foreach($aliases as $topic=>$terms)foreach($terms as $term){$found=str_contains($q,$term);if(!$found&&strlen($term)>=6&&!str_contains($term,' '))foreach($words as $word)if(strlen($word)>=6&&strlen($word)<=40&&levenshtein($word,$term)<=1)$found=true;if($found){$topics[]=$topic;break;}}
        if(in_array('Certificate of Indigency',$topics,true)&&!preg_match('/\b(?:certification|sertipikasyon|certfication)\b/u',$q))$topics=array_values(array_diff($topics,['Barangay Certification']));
        if(preg_match('/\b(?:document|dokumento|papeles|clearance)\b/u',$q)&&!array_intersect($topics,array_keys(DocumentRequestCatalog::services())))$topics=array_merge(array_keys(DocumentRequestCatalog::services()),$topics);
        if($context!==null&&(preg_match('/\b(?:how much|magkano|fee|price|presyo|requirements?|kailangan|needed|paano|how|then|next|saan)\b/u',$q)||$topics===[]))array_unshift($topics,$context);
        $topics=array_slice(array_values(array_unique($topics)),0,4);
        $intent=preg_match('/\b(?:magkano|fee|cost|price|presyo|how much)\b/u',$q)?'current_fees':(preg_match('/\b(?:requirements?|kailangan|needed|dala)\b/u',$q)?'requirements':(preg_match('/\b(?:where|saan|navigate|pindutin)\b/u',$q)?'navigation':'workflow'));
        $documents=array_values(array_intersect($topics,array_keys(DocumentRequestCatalog::services())));
        if($documents!==[]&&in_array($intent,['current_fees','requirements'],true))$topics=$documents;
        $filipinoMarkers=preg_match_all('/\b(?:paano|pano|panu|ano|anu|magkano|magkno|saan|san|bakit|ako|ko|mo|po|opo|ba|kailangan|kelangan|bayad|magrehistro|rehistro|reklamo|resibo|oras|kuha|kumuha|makakuha|pwede|puwede|pede|paki|pakisuyo|gusto|pumunta|ngayon|bukas)\b/u',$q);
        // Borrowed service nouns alone do not turn a Tagalog sentence into Taglish.
        $englishMarkers=preg_match_all('/\b(?:how|what|where|when|why|which|who|can|could|does|do|is|are|please|check|find|need|pay|view|status)\b/u',$q);
        $language=$filipinoMarkers===0?'english':($englishMarkers===0?'filipino':'mixed_english_filipino');
        return ['topics'=>$topics,'intent'=>$intent,'language'=>$language,'sensitive'=>$private];
    }
    private static function fact(string $topic,string $text,array $actions=[]):array
    {return ['topic'=>$topic,'text'=>$text,'reference'=>'oroconnect-workflow:'.$topic,'version'=>'feature10-20261205','sha256'=>hash('sha256',$text),'actions'=>$actions];}
    public static function facts(array $request,callable $feeLookup,?Closure $requirements,?Closure $schedule):array
    {
        $facts=[];
        foreach($request['topics']as $topic){
            if(array_key_exists($topic,DocumentRequestCatalog::services())){
                $text=$topic.': residents request using their existing verified profile. Prices are configured by authorized administrators; submitted requests preserve their saved fee. Pay physically upon pickup at Barangay Hall; there is no online payment. Staff prepare, generate and print the document. Requester verification and any actual payment confirmation precede release. Free documents need no payment confirmation. Eligible requests are automatically approved only when the configured eligibility rules pass; incomplete or uncertain requests are not automatically approved.';
                $fee=$feeLookup($topic);if($fee===null)$text.=' Current price is not configured; ask the office.';
                else {if(!is_int($fee['amount_centavos']??null)||$fee['amount_centavos']<0||($fee['currency']??'PHP')!=='PHP')throw new DocumentWorkflowException('Current pricing is unavailable.',503);$text.=' Current configured price: PHP '.number_format($fee['amount_centavos']/100,2,'.','').'.';}
                $view=$requirements===null?null:$requirements($topic);
                if(is_array($view)&&($view['configured']??false)===true){
                    $labels=array_column($view['supporting_requirements']??[],'label');foreach($labels as $label)if(!is_string($label)||strlen($label)>1000)throw new DocumentWorkflowException('Requirements are unavailable.',503);
                    $text.=' Configured supporting requirements: '.($labels?implode('; ',$labels):'none listed in this policy').'.';
                    $text.=' Automatic eligibility processing: '.(($view['automatic_approval_enabled']??false)?'enabled in the configured service policy.':'not enabled in the current service policy.');
                }else $text.=' Approved supporting requirements are not configured; do not assume that none are required.';
                $f=self::fact($topic,$text,['documents','requests']);if($fee!==null)$f['fee_version']=(string)($fee['id']??'current-backend');
                if(is_array($view)&&is_string($view['version']??null)&&is_string($view['sha256']??null)&&preg_match('/^[a-f0-9]{64}$/D',$view['sha256']))$f['policy_source']=['version'=>$view['version'],'sha256'=>$view['sha256']];
                if($request['intent']==='current_fees'){
                    $amount=$fee===null?null:'PHP '.number_format($fee['amount_centavos']/100,2,'.','');
                    $f['guide']=match($request['language']){
                        'filipino'=>$amount===null?"Hindi pa nakatakda ang bayad para sa $topic. Magtanong sa barangay.":($fee['amount_centavos']===0?"Walang bayad ang $topic ($amount).":"$topic: $amount. Magbayad sa Barangay Hall sa pagkuha."),
                        'mixed_english_filipino'=>$amount===null?"Wala pang configured fee para sa $topic. Ask the barangay office.":($fee['amount_centavos']===0?"Free ang $topic ($amount). No payment needed.":"$topic: $amount. Pay upon pickup sa Barangay Hall."),
                        default=>$amount===null?"The fee for $topic is not configured. Ask the barangay office.":($fee['amount_centavos']===0?"$topic is free ($amount). No payment is required.":"$topic: $amount. Pay upon pickup at Barangay Hall.")};
                }elseif($request['intent']==='requirements'){
                    $labels=is_array($view)&&($view['configured']??false)?array_column($view['supporting_requirements']??[],'label'):null;
                    $f['guide']=match($request['language']){
                        'filipino'=>$labels===null?"Hindi pa nakatakda ang mga kinakailangan para sa $topic. Magtanong sa barangay.":"Mga kinakailangan para sa $topic: ".($labels?implode('; ',$labels):'walang nakalista sa kasalukuyang patakaran').'.',
                        'mixed_english_filipino'=>$labels===null?"Wala pang configured requirements para sa $topic. Ask the barangay office.":"Requirements para sa $topic: ".($labels?implode('; ',$labels):'none listed in the current policy').'.',
                        default=>$labels===null?"Requirements for $topic are not configured. Ask the barangay office.":"Requirements for $topic: ".($labels?implode('; ',$labels):'none listed in the current policy').'.'};
                }elseif($request['language']!=='english')$f['guide']=$request['language']==='filipino'?"Piliin ang $topic sa Documents, suriin ang impormasyon at mga kinakailangan, at isumite. Tingnan ang My Requests para sa kalagayan ng kahilingan.":"Piliin ang $topic sa Documents, review your details and requirements, then submit. Check My Requests para sa updates.";
                $facts[]=$f;
            }elseif($topic==='registration')$facts[]=self::fact($topic,'Registration starts with supported ID selection and ID capture before OCR autofill, resident review/correction, required fields, versioned consent and required email OTP. Categories: Philippine National ID, Philippine Postal ID and Philippine Driver’s License. Actual document variants/sides and privacy policies require approval; Postal ID layout is unresolved. OCR is not proof of identity. Genuine liveness and face comparison, authoritative identity/residency/duplicate checks, approved calibrated thresholds and all eligibility conditions must pass for server-owned automatic account approval. Genuine verification/production activation is not accepted yet. Failed, unsupported or uncertain cases remain pending/manual review. The app cannot approve an account. Never share ID images, passwords, OTP or biometrics in chat.',['profile']);
            elseif($topic==='appointments'){
                $text='Choose an eligible official, purpose and preferred date. OroConnect assigns the earliest eligible available time on that same date and automatically confirms a valid booking; routine administrator approval and manual time selection are not required. A full or blocked date requires another date and is never silently moved. Actual working days/hours/duration/breaks/holidays and capacity require saved administrator configuration. Attend at Barangay Hall. Owned future bookings may be cancelled or rescheduled through the authorized appointment screen.';
                $s=$schedule===null?null:$schedule();if(is_array($s)&&($s['policy_configured']??false)===true){$text.=' For '.$s['date'].': configured hours '.$s['start_working_time'].' to '.$s['end_working_time'].' Asia/Manila. '.($s['is_unavailable']?'Closed to new bookings.':'Availability is rechecked on submission.');}
                else $text.=' No confirmed current operating schedule is available in this answer.';
                $facts[]=self::fact($topic,$text,['appointment']);
            }elseif($topic==='receipts')$facts[]=self::fact($topic,'Residents pay physically at Barangay Hall upon pickup, not through OroConnect. Authorized staff record actual physical payment. Digital transaction/receipt records reflect confirmed payments, not merely submitted requests; they are not asserted official fiscal-series receipts. Free documents do not need unnecessary payment confirmation. Residents may view only their own records.',['receipts']);
            elseif($topic==='complaints')$facts[]=self::fact($topic,'Use Submit Complaint with a supported category, description and optional subject/photo. Your signed-in verified profile is reused. A valid complaint is automatically received with a tracking reference; there is no routine administrator approval. Receipt does not confirm the allegations. In My Complaints view your own received, under review, in progress, resolved or closed status, recorded history, official responses and resolution. Authorized barangay personnel investigate, respond and record an actual resolution; exceptional closures require a reason and preserve history. In-app updates are recorded; configured authorized SMS is optional and delivery is not assumed. OroConnect is not emergency dispatch; contact official emergency services directly using verified contacts for urgent danger. OroBot provides guidance only and cannot submit, resolve or change a complaint, verify allegations or invent resolutions. Do not put private complaint details into this chat.',['complaint']);
            elseif($topic==='navigation')$facts[]=self::fact($topic,'Use the provided app navigation buttons to open Documents, Book Appointment, My Requests, My Receipts, Profile or Submit Complaint. Opening a screen does not submit or approve anything.',['documents','appointment','requests','receipts','profile','complaint']);
            else $facts[]=self::fact($topic,'OroBot is OroConnect’s virtual assistant, not a barangay official. General service guidance is available. Contact numbers, addresses beyond Barangay Hall, opening hours and local policies require current approved source content; no unconfigured contact or policy is assumed.',['documents','appointment']);
        }
        foreach($facts as &$fact)if(!isset($fact['guide'])&&$request['language']!=='english'){
            $filipino=$request['language']==='filipino';
            $fact['guide']=match($fact['topic']){
                'registration'=>$filipino?'Piliin ang uri ng ID, suriin at itama ang nabasang impormasyon, beripikahin ang email gamit ang OTP, gumawa ng password, at isumite. Ang hindi tiyak na tugma sa Masterlist ay susuriin ng administrator.':'Choose your ID, review the OCR details, verify your email OTP, create a password, then submit. Kapag hindi tiyak ang Masterlist match, administrator review ang susunod.',
                'appointments'=>$filipino?'Piliin ang opisyal, layunin at petsa sa Book Appointment. Awtomatikong itatalaga ang unang bakanteng oras sa petsang iyon. Maaaring baguhin o kanselahin ang sariling darating na appointment.':'Choose an official, purpose and date sa Book Appointment. The app assigns the earliest available time that day. Sa appointment screen puwedeng mag-reschedule o cancel.',
                'receipts'=>$filipino?'Magbayad sa Barangay Hall sa pagkuha ng dokumento. Itatala ng awtorisadong cashier ang natanggap na bayad at resibo. Walang kailangang bayad sa libreng dokumento.':'Pay upon pickup sa Barangay Hall. Authorized cashier ang magre-record ng payment at receipt. Free documents need no payment.',
                'complaints'=>$filipino?'Pumunta sa Submit Complaint, ilagay ang reklamo at opsyonal na larawan, at isumite. Tingnan ang My Complaints para sa tugon at kalagayan nito.':'Open Submit Complaint, add your complaint and optional photo, then submit. Sa My Complaints makikita ang response at status.',
                'navigation'=>$filipino?'Gamitin ang Documents, Book Appointment, My Requests, My Receipts, Profile o Submit Complaint sa app.':'Use Documents, Book Appointment, My Requests, My Receipts, Profile o Submit Complaint sa app.',
                default=>$filipino?'Magtanong sa barangay para sa kumpirmadong oras at impormasyon sa pakikipag-ugnayan.':'Ask the barangay office para sa confirmed hours at contact details.'};
        }unset($fact);
        return $facts;
    }
    /** Shared fail-closed validator. JSON object member order has no meaning. */
    public static function validatedExplanation(mixed $value,array $facts):string
    {
        if(!is_array($value))throw new RuntimeException('INVALID_GROUNDED_ANSWER');
        $keys=array_keys($value);sort($keys);
        if($keys!==['explanation','source_indexes']||!is_string($value['explanation'])||trim($value['explanation'])===''||strlen($value['explanation'])>5000||preg_match('//u',$value['explanation'])!==1||preg_match('/https?:|@|[<>]|\b(?:password|otp|api[_ ]?key|bearer)\s*[:=]/iu',$value['explanation'])||!is_array($value['source_indexes'])||!array_is_list($value['source_indexes'])||!$value['source_indexes']||count($value['source_indexes'])>count($facts))throw new RuntimeException('INVALID_GROUNDED_ANSWER');
        foreach($value['source_indexes']as $i)if(!is_int($i)||!isset($facts[$i]))throw new RuntimeException('INVALID_SOURCE');
        // Reject new numeric assertions; exact prices/hours still come from server facts.
        $body=implode(' ',array_column($facts,'text'));preg_match_all('/[0-9]+(?:[.:][0-9]+)*/',$value['explanation'],$nums);preg_match_all('/[0-9]+(?:[.:][0-9]+)*/',$body,$known);foreach($nums[0]as $n)if(!in_array($n,$known[0],true))throw new RuntimeException('UNSOURCED_NUMBER');
        return trim($value['explanation']);
    }
    public static function reply(array $request,array $facts,?Closure $provider):array
    {
        if($request['sensitive'])return ['mode'=>'privacy_blocked','answer'=>'Please ask a general service question. Do not send personal information, ID numbers/images, passwords, OTP, tokens or biometric evidence.','provider_used'=>false,'sources'=>[],'actions'=>[],'context_service'=>null];
        if(!$facts)return ['mode'=>'guide_unavailable','answer'=>'I can help with registration, documents, prices, pay upon pickup, receipts, appointments, complaints and app navigation. Which service do you need?','provider_used'=>false,'sources'=>[],'actions'=>[],'context_service'=>null];
        $used=false;$explanation='';
        if($provider!==null){try{
            $public=['request'=>array_intersect_key($request,array_flip(['topics','intent','language'])),'facts'=>array_map(static fn($f)=>array_intersect_key($f,array_flip(['topic','text','reference'])),array_values($facts))];
            $explanation=self::validatedExplanation($provider($public),$facts);$used=true;
        }catch(Throwable $error){
            // Fixed operational codes only: never persist prompts, model prose,
            // exception traces, identifiers or arbitrary provider error messages.
            $reason=$error->getMessage();
            $allowed=['LOCAL_LLAMA_DEADLINE','LOCAL_LLAMA_UNAVAILABLE','LOCAL_LLAMA_INCOMPLETE',
                'LOCAL_LLAMA_OUTPUT_SCHEMA','LOCAL_LLAMA_INVALID_JSON','LOCAL_LLAMA_RESPONSE_BOUND',
                'LOCAL_LLAMA_DUPLICATE_KEY','LOCAL_LLAMA_CONTEXT_BOUND','LOCAL_LLAMA_PUBLIC_INPUT_REQUIRED',
                'LOCAL_LLAMA_ADMISSION_REQUIRED','LOCAL_AI_BUSY','LOCAL_AI_INSUFFICIENT_MEMORY',
                'INVALID_GROUNDED_ANSWER','INVALID_SOURCE','UNSOURCED_NUMBER'];
            error_log('[orobot] provider_fallback reason='.(in_array($reason,$allowed,true)?$reason:'PROVIDER_RESULT_UNCONFIRMED'));
            /* Never echo provider payloads/errors or label fallback as AI. */
        }}
        $sources=[];$actions=[];foreach($facts as $f){$citation=['reference'=>$f['reference'],'version'=>$f['version'],'sha256'=>$f['sha256']];
            // Keep the live fee/policy lineage beside the exact rendered fact hash.
            if(isset($f['fee_version']))$citation['fee_version']=$f['fee_version'];
            if(isset($f['policy_source']))$citation['policy_source']=$f['policy_source'];
            $sources[]=$citation;foreach($f['actions']??[]as $a)if(in_array($a,self::ACTIONS,true))$actions[]=$a;}
        $details=implode("\n\n",array_map(static fn($f)=>$f['guide']??$f['text'],$facts));
        return ['mode'=>$used?'ai_grounded_conversation':'approved_guide','answer'=>$used?$explanation:$details,'provider_used'=>$used,'sources'=>$sources,'actions'=>array_values(array_unique($actions)),'context_service'=>$request['topics'][0]??null,'language'=>$request['language'],'privacy'=>'Only public topic/intent/language and source facts may reach the AI; raw chat text/history are not sent.'];
    }
}
