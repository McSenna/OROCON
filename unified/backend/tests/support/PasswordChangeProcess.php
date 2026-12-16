<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require_once __DIR__.'/FunctionalDatabase.php';
require_once __DIR__.'/../../services/PasswordChangeService.php';
oc05FunctionalDatabase();
$request=json_decode(file_get_contents($argv[1]),true,32,JSON_THROW_ON_ERROR);
final class PasswordFaultPdo extends PDO {
    public string $fault='';private int $commits=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (($this->fault==='update_false' && str_starts_with($query,'UPDATE users'))) return false;
        if (($this->fault==='update_throw' && str_starts_with($query,'UPDATE users'))
            || ($this->fault==='reset' && str_starts_with($query,'DELETE FROM rate_limit_events'))
            || ($this->fault==='reserve' && str_starts_with($query,'INSERT INTO rate_limit_events'))
            || ($this->fault==='count' && str_starts_with($query,'SELECT COUNT(*) FROM rate_limit_events'))
            || ($this->fault==='retire' && str_starts_with($query,'UPDATE admin_login_otps'))) throw new RuntimeException('Synthetic sensitive failure.');
        return parent::prepare($query,$options);
    }
    public function commit(): bool {
        $this->commits++;
        if ($this->commits===2 && $this->fault==='commit_before') return false;
        $result=parent::commit();
        if ($this->commits===2 && $this->fault==='commit_lost') return false;
        return $result;
    }
}
$config=oroconnect_func_load_config();oroconnect_func_assert_config($config);
$pdo=new PasswordFaultPdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$identity=$pdo->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
if ($identity['db']!=='oroconnect_func_test' || (int)$identity['port']!==3307 || strtolower(str_replace('\\','/',$identity['datadir']))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/') exit(2);
$pdo->fault=$request['fault']??'';
try {
    $result=PasswordChangeService::change($pdo,(int)$request['user'],$request['current'],$request['next'],static function(#[SensitiveParameter] string $value,#[SensitiveParameter] string $hash) use ($request): bool {
        file_put_contents($request['base'].'/proofs',"proof\n",FILE_APPEND|LOCK_EX);
        if ($request['barrier']??false) {
            file_put_contents($request['base'].'/entered','ready');$deadline=microtime(true)+10;
            do {clearstatcache(true,$request['base'].'/hold');if (!is_file($request['base'].'/hold')) break;if (microtime(true)>$deadline) throw new RuntimeException('Synthetic barrier unavailable.');usleep(10000);}while(true);
        }
        return password_verify($value,$hash);
    });
} catch (PasswordChangeUnconfirmed $e) {$result=['ok'=>false,'status'=>503,'unconfirmed'=>true];}
catch (Throwable $e) {
    if ($e instanceof PDOException && (str_contains($e->getMessage(),'[2002]') || str_contains($e->getMessage(),'server has gone away'))) {fwrite(STDERR,"Database unavailable; testing stopped.\n");exit(2);}
    $result=['ok'=>false,'status'=>503];
}
echo json_encode($result),PHP_EOL;
