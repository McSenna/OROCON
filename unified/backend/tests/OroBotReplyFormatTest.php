<?php
declare(strict_types=1);
require_once __DIR__.'/../services/OroBotConversation.php';
$checks=0;
function checked(bool $v):void{global $checks;$checks++;if(!$v)throw new RuntimeException('REPLY_FORMAT_REGRESSION');}
$request=OroBotConversation::request('appointment',null);
$facts=OroBotConversation::facts($request,fn()=>null,null,null);
$valid=['explanation'=>'Use the appointment screen.','source_indexes'=>[0]];
foreach([$valid,array_reverse($valid,true)]as $value){
    checked(OroBotConversation::validatedExplanation($value,$facts)===$valid['explanation']);
    $reply=OroBotConversation::reply($request,$facts,fn()=>$value);
    checked($reply['provider_used']===true&&$reply['mode']==='ai_grounded_conversation');
}
foreach([null,'invalid',[],['explanation'=>'text'],['source_indexes'=>[0]],
    $valid+['approved'=>true],array_replace($valid,['source_indexes'=>['0']]),
    array_replace($valid,['source_indexes'=>[1]]),array_replace($valid,['source_indexes'=>[]]),
    array_replace($valid,['source_indexes'=>['a'=>0]]),array_replace($valid,['explanation'=>' ']),
    array_replace($valid,['explanation'=>"\xff"]),array_replace($valid,['explanation'=>str_repeat('x',5001)]),
    array_replace($valid,['explanation'=>'Pay PHP 999.99.']),array_replace($valid,['explanation'=>'https://example.invalid']),
    array_replace($valid,['explanation'=>'<b>Unsafe</b>']),array_replace($valid,['explanation'=>'otp=fictional']),
    array_replace($valid,['explanation'=>false]),array_replace($valid,['source_indexes'=>[0,0]])
]as $value){
    $rejected=false;try{OroBotConversation::validatedExplanation($value,$facts);}catch(RuntimeException){$rejected=true;}
    checked($rejected);
    $reply=OroBotConversation::reply($request,$facts,fn()=>$value);
    checked(!$reply['provider_used']&&$reply['mode']==='approved_guide');
}
echo json_encode(['status'=>'PASS','checks'=>$checks,'database_connections'=>0,'model_calls'=>0]),PHP_EOL;
