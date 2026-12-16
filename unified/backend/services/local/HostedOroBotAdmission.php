<?php
declare(strict_types=1);
require_once __DIR__.'/LocalLlamaOroBot.php';

/** Actual fixed Linux service/kernel observations; never takes HTTP scores/flags. */
final class HostedOroBotAdmission
{
    public const UNIT='oroconnect-orobot.service';
    public const GROUP='/system.slice/oroconnect-orobot.service';
    public const ROOT='/opt/oroconnect-local-ai-benchmark-20261206-r1/work';
    public const CODE='/opt/oroconnect-release-runtime-20261208-r1/release_orobot.py';
    public const RECEIPT='/run/oroconnect-orobot-runtime/ADMISSION.json';

    public function __construct(private readonly string $guardPin,private readonly string $installationPin,private readonly string $serverPin)
    {
        foreach([$guardPin,$installationPin,$serverPin]as $pin)if(!preg_match('/^[a-f0-9]{64}$/D',$pin))throw new RuntimeException('HOSTED_OROBOT_BINDING_REQUIRED');
    }

    public static function arguments():array
    {
        return [self::ROOT.'/runtime/llama-b13017/llama-server','--model',self::ROOT.'/models/qwen3-0.6b-Q4_K_M.gguf',
            '--alias','qwen3:0.6b','--host','127.0.0.1','--port','11434','--parallel','1','--threads','1','--threads-batch','1',
            '--threads-http','1','--ctx-size','2048','--n-gpu-layers','0','--jinja','--log-disable','--no-webui','--no-context-shift'];
    }

    private static function bytes(string $path,int $limit):string
    {
        $v=@file_get_contents($path,false,null,0,$limit+1);
        if(!is_string($v)||strlen($v)>$limit)throw new RuntimeException('HOSTED_OROBOT_OBSERVATION_UNAVAILABLE');
        return $v;
    }

    private static function properties():array
    {
        $names='Id,ActiveState,MainPID,InvocationID,ControlGroup,DynamicUser,NoNewPrivileges,ProtectSystem,ProtectHome,PrivateDevices,MemoryMax,MemorySwapMax,SystemCallFilter,IPAddressDeny';
        $p=proc_open(['/usr/bin/systemctl','show',self::UNIT,'--property='.$names,'--no-pager'],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($p))throw new RuntimeException('HOSTED_OROBOT_UNIT_UNAVAILABLE');
        $out='';$error='';$code=null;$due=microtime(true)+3;
        fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);
        try{
            do{
                $out.=stream_get_contents($pipes[1]);$error.=stream_get_contents($pipes[2]);
                if(strlen($out)>16384||strlen($error)>8192)throw new RuntimeException('HOSTED_OROBOT_OBSERVATION_BOUND');
                $s=proc_get_status($p);
                if(!$s['running']){$code=$s['exitcode'];break;}
                if(microtime(true)>$due)throw new RuntimeException('HOSTED_OROBOT_OBSERVATION_DEADLINE');
                usleep(10000);
            }while(true);
            $out.=stream_get_contents($pipes[1]);
            if($code!==0)throw new RuntimeException('HOSTED_OROBOT_UNIT_UNAVAILABLE');
        }finally{
            $s=proc_get_status($p);if($s['running'])proc_terminate($p);
            fclose($pipes[1]);fclose($pipes[2]);proc_close($p);
        }
        $values=[];
        foreach(explode("\n",trim($out))as $line){$pair=explode('=',$line,2);if(count($pair)===2)$values[$pair[0]]=$pair[1];}
        return $values;
    }

    /** Pure validator also exercised with fictional protocol fixtures offline. */
    public function validate(array $unit,array $receipt,array $native):array
    {
        if(($unit['Id']??null)!==self::UNIT||($unit['ActiveState']??null)!=='active'||($unit['ControlGroup']??null)!==self::GROUP
            ||!preg_match('/^[a-f0-9]{32}$/D',$unit['InvocationID']??'')||!ctype_digit((string)($unit['MainPID']??''))
            ||(int)$unit['MainPID']<2||($receipt['guard_pid']??null)!==(int)$unit['MainPID']
            ||($receipt['invocation_id']??null)!==$unit['InvocationID'])throw new RuntimeException('HOSTED_OROBOT_UNIT_IDENTITY_REQUIRED');
        foreach(['DynamicUser'=>'yes','NoNewPrivileges'=>'yes','ProtectSystem'=>'strict','ProtectHome'=>'yes','PrivateDevices'=>'yes',
            'MemoryMax'=>'2147483648','MemorySwapMax'=>'0']as $key=>$value)
            if(($unit[$key]??null)!==$value)throw new RuntimeException('HOSTED_OROBOT_UNIT_ISOLATION_REQUIRED');
        $filter=$unit['SystemCallFilter']??'';
        if(!str_starts_with($filter,'~')||!preg_match('/(?:^|\s|~)connect(?:\s|$)/D',$filter)
            ||!str_contains($unit['IPAddressDeny']??'','0.0.0.0/0'))throw new RuntimeException('HOSTED_OROBOT_NETWORK_ISOLATION_REQUIRED');
        if(($receipt['schema']??null)!=='oroconnect.hosted-orobot-admission.v1'||($receipt['unit']??null)!==self::UNIT
            ||($receipt['guard_sha256']??null)!==$this->guardPin||($receipt['installed_manifest_sha256']??null)!==$this->installationPin
            ||($receipt['model_sha256']??null)!==LocalLlamaQwenProvider::MODEL_SHA256||($receipt['server_sha256']??null)!==$this->serverPin
            ||($receipt['native_guard_sha256']??null)!=='d50b16678b14463186ed153f18e965230b665d7c7ea295a96c348b25228b452a'
            ||($receipt['outbound_connect_denied']??null)!==true||($receipt['server_arguments']??null)!==self::arguments()
            ||!is_int($receipt['server_pid']??null)||$receipt['server_pid']<2)
            throw new RuntimeException('HOSTED_OROBOT_ARTIFACT_BINDING_REQUIRED');
        foreach(['guard_group','server_group']as $key)if(($native[$key]??null)!==self::GROUP)throw new RuntimeException('HOSTED_OROBOT_PROCESS_GROUP_REQUIRED');
        if(!is_int($native['uid']??null)||$native['uid']===0||($native['guard_uid']??null)!==$native['uid']||($native['server_uid']??null)!==$native['uid']
            ||($native['guard_affinity']??null)!=='0'||($native['server_affinity']??null)!=='0'||($native['guard_seccomp']??null)!=='2'
            ||($native['guard_arguments']??null)!==['/usr/bin/python3','-I','-S','-B',self::CODE]||($native['server_arguments']??null)!==self::arguments())
            throw new RuntimeException('HOSTED_OROBOT_PROCESS_CUSTODY_REQUIRED');
        if(($native['memory_max']??null)!==2147483648||($native['swap_max']??null)!==0||($native['swap_current']??null)!==0
            ||!is_int($native['quota']??null)||!is_int($native['period']??null)||$native['period']<=0||$native['quota']<=0||$native['quota']>$native['period']
            ||!is_int($native['memory_current']??null)||$native['memory_current']<0||$native['memory_current']>$native['memory_max'])
            throw new RuntimeException('HOSTED_OROBOT_RESOURCE_LIMIT_REQUIRED');
        foreach(['max','oom','oom_kill']as $key)if(($native['events'][$key]??null)!==0)throw new RuntimeException('HOSTED_OROBOT_MEMORY_EVENT_STOP');
        if(($native['listener']??null)!=='0100007F:2CAA')throw new RuntimeException('HOSTED_OROBOT_LOOPBACK_LISTENER_REQUIRED');
        return LocalLlamaQwenProvider::requiredAdmission();
    }

    public function __invoke():array
    {
        if(PHP_OS_FAMILY!=='Linux')throw new RuntimeException('HOSTED_OROBOT_LINUX_REQUIRED');
        $unit=self::properties();$pid=(int)($unit['MainPID']??0);
        if($pid<2)throw new RuntimeException('HOSTED_OROBOT_PROCESS_REQUIRED');
        $s=@lstat(self::RECEIPT);
        if(!$s||is_link(self::RECEIPT)||realpath(self::RECEIPT)!==self::RECEIPT||($s['mode']&0170000)!==0100000
            ||($s['mode']&0777)!==0444||$s['nlink']!==1||$s['size']>16384)throw new RuntimeException('HOSTED_OROBOT_RECEIPT_CUSTODY_REQUIRED');
        $receipt=json_decode(self::bytes(self::RECEIPT,16384),true,12,JSON_THROW_ON_ERROR);
        if(!is_array($receipt))throw new RuntimeException('HOSTED_OROBOT_RECEIPT_REQUIRED');
        $metadata=[];
        foreach(['guard'=>$pid,'server'=>(int)($receipt['server_pid']??0)]as $kind=>$process){
            if($process<2)throw new RuntimeException('HOSTED_OROBOT_PROCESS_REQUIRED');
            $status=self::bytes('/proc/'.$process.'/status',16384);
            if(!preg_match('/^Uid:\s+(\d+)\s+\1\s+\1\s+\1\s*$/m',$status,$uid)
                ||!preg_match('/^Cpus_allowed_list:\s*(\S+)$/m',$status,$affinity)
                ||!preg_match('/^Seccomp:\s*(\d+)$/m',$status,$seccomp))throw new RuntimeException('HOSTED_OROBOT_PROCESS_STATUS_REQUIRED');
            $metadata[$kind.'_uid']=(int)$uid[1];$metadata[$kind.'_affinity']=$affinity[1];$metadata[$kind.'_seccomp']=$seccomp[1];
            $metadata[$kind.'_arguments']=explode("\0",rtrim(self::bytes('/proc/'.$process.'/cmdline',8192),"\0"));
            $group=self::bytes('/proc/'.$process.'/cgroup',4096);
            if(!preg_match('/^0::([^\r\n]+)$/m',$group,$match))throw new RuntimeException('HOSTED_OROBOT_CGROUP_REQUIRED');
            $metadata[$kind.'_group']=$match[1];
        }
        $metadata['uid']=$s['uid'];
        $cg='/sys/fs/cgroup'.self::GROUP;
        foreach(['memory.max'=>'memory_max','memory.current'=>'memory_current','memory.swap.max'=>'swap_max','memory.swap.current'=>'swap_current']as $file=>$key){
            $value=trim(self::bytes($cg.'/'.$file,128));
            if(!ctype_digit($value))throw new RuntimeException('HOSTED_OROBOT_FINITE_LIMIT_REQUIRED');
            $metadata[$key]=(int)$value;
        }
        $parts=preg_split('/\s+/',trim(self::bytes($cg.'/cpu.max',128)));
        if(count($parts)!==2||!ctype_digit($parts[0])||!ctype_digit($parts[1]))throw new RuntimeException('HOSTED_OROBOT_CPU_QUOTA_REQUIRED');
        $metadata['quota']=(int)$parts[0];$metadata['period']=(int)$parts[1];$metadata['events']=[];
        foreach(explode("\n",trim(self::bytes($cg.'/memory.events',2048)))as $line){$pair=explode(' ',$line,2);if(count($pair)===2)$metadata['events'][$pair[0]]=(int)$pair[1];}
        $listeners=[];
        foreach(explode("\n",self::bytes('/proc/net/tcp',1048576))as $line){
            $fields=preg_split('/\s+/',trim($line));
            if(count($fields)>3&&$fields[3]==='0A'&&str_ends_with($fields[1],':2CAA'))$listeners[]=$fields[1];
        }
        $metadata['listener']=$listeners===['0100007F:2CAA']?'0100007F:2CAA':null;
        $file=@lstat(self::CODE);
        if(!$file||is_link(self::CODE)||$file['uid']!==0||($file['mode']&0222)!==0||$file['nlink']!==1
            ||!hash_equals($this->guardPin,hash_file('sha256',self::CODE)))throw new RuntimeException('HOSTED_OROBOT_GUARD_SOURCE_CHANGED');
        $answer=$this->validate($unit,$receipt,$metadata);
        clearstatcache(true,self::RECEIPT);$after=lstat(self::RECEIPT);
        foreach(['dev','ino','uid','gid','mode','nlink','size','mtime','ctime']as $key)if($s[$key]!==$after[$key])throw new RuntimeException('HOSTED_OROBOT_RECEIPT_CHANGED');
        $again=self::properties();
        foreach(['MainPID','InvocationID','ActiveState','ControlGroup']as $key)if(($unit[$key]??null)!==($again[$key]??null))throw new RuntimeException('HOSTED_OROBOT_GENERATION_CHANGED');
        return $answer;
    }
}
