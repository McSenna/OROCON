<?php
declare(strict_types=1);
require_once __DIR__.'/FunctionalDatabase.php';
require_once __DIR__.'/../../services/ResidentUpdateService.php';
require_once __DIR__.'/../../helpers/credential_version.php';
oc05FunctionalDatabase();$request=json_decode(file_get_contents($argv[1]),true,32,JSON_THROW_ON_ERROR);
final class ResidentRaceStatement extends PDOStatement {
    protected function __construct(private string $base){}
    public function execute(?array $params=null): bool {
        $result=parent::execute($params);
        if (str_contains($this->queryString,'SELECT role') && str_contains($this->queryString,'FROM users')) {
            file_put_contents($this->base.'/actor_read','ready');$until=microtime(true)+15;
            do{clearstatcache(true,$this->base.'/release');if(is_file($this->base.'/release'))break;if(microtime(true)>$until)throw new RuntimeException('Synthetic authorization barrier unavailable.');usleep(10000);}while(true);
        }
        return $result;
    }
}
$config=oroconnect_func_load_config();
$pdo=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
if(!CredentialVersion::enabled($pdo))exit(2);
file_put_contents($request['base'].'/thread',(string)$pdo->query('SELECT CONNECTION_ID()')->fetchColumn());
try{
    if(($request['action']??'update')==='revoke'){
        $pdo->prepare("UPDATE users SET role='resident' WHERE id=?")->execute([$request['admin']]);file_put_contents($request['base'].'/revoked','ready');$result=['status'=>200];
    }else{
        $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS,[ResidentRaceStatement::class,[$request['base']]]);
        $payload=['update_token'=>$request['token'],'occupation'=>'Synthetic race update'];
        if(($request['workflow']??'profile')==='status')ResidentUpdateService::changeStatus($pdo,(int)$request['admin'],(int)$request['resident'],['update_token'=>$request['token'],'masterlist_status'=>'inactive','reason'=>'Synthetic race test'],'0');
        else ResidentUpdateService::update($pdo,(int)$request['admin'],(int)$request['resident'],$payload,'0');
        $result=['status'=>200];
    }
}catch(ResidentUpdateException $e){$result=['status'=>$e->getCode()];}
catch(Throwable $e){if(str_contains($e->getMessage(),'[2002]')||str_contains($e->getMessage(),'server has gone away')){fwrite(STDERR,"Database unavailable; testing stopped.\n");exit(2);}$result=['status'=>500];}
echo json_encode($result),PHP_EOL;
