<?php
declare(strict_types=1);

/** Trusted deployment pins only; never construct from a request or an uploaded file. */
final class LocalVisionProcess
{
    public function __construct(private readonly string $python,private readonly string $worker,
        private readonly string $workerPin,private readonly string $manifest,private readonly string $manifestPin){}
    public function __invoke(array $job):array
    {
        foreach([[$this->worker,$this->workerPin],[$this->manifest,$this->manifestPin]]as [$path,$pin]){
            if(!is_file($path)||is_link($path)||strcasecmp(realpath($path)?:'',$path)!==0||filesize($path)>100000
                ||!preg_match('/^[a-f0-9]{64}$/D',$pin)||!hash_equals($pin,hash_file('sha256',$path)))throw new RuntimeException('LOCAL_WORKER_PIN_REQUIRED');
        }
        if(!is_file($this->python)||is_link($this->python)||strcasecmp(realpath($this->python)?:'',$this->python)!==0)throw new RuntimeException('LOCAL_PYTHON_REQUIRED');
        $input=json_encode($job,JSON_THROW_ON_ERROR);if(strlen($input)>11000000)throw new RuntimeException('LOCAL_INPUT_BOUND');
        $p=proc_open([$this->python,'-I','-B',$this->worker,'--stdin',$this->manifest,$this->manifestPin],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname($this->worker),
            ['SystemRoot'=>getenv('SystemRoot')?:'','OMP_NUM_THREADS'=>'1','OPENBLAS_NUM_THREADS'=>'1'],['bypass_shell'=>true]);
        if(!is_resource($p))throw new RuntimeException('LOCAL_WORKER_UNAVAILABLE');
        $out='';$offset=0;$closed=false;$deadline=microtime(true)+30;$exit=null;
        foreach($pipes as $pipe)stream_set_blocking($pipe,false);
        try{
            while(true){
                if(microtime(true)>$deadline)throw new RuntimeException('LOCAL_WORKER_TIMEOUT');
                if(!$closed){$n=@fwrite($pipes[0],substr($input,$offset,65536));if($n===false)throw new RuntimeException('LOCAL_WORKER_INPUT');$offset+=$n;if($offset===strlen($input)){fclose($pipes[0]);$closed=true;}}
                $chunk=stream_get_contents($pipes[1],16385);if($chunk!==false)$out.=$chunk;
                stream_get_contents($pipes[2],4096); // Discard private dependency diagnostics.
                if(strlen($out)>16384)throw new RuntimeException('LOCAL_WORKER_OUTPUT_BOUND');
                $s=proc_get_status($p);if(!$s['running']){$exit=$s['exitcode'];$out.=stream_get_contents($pipes[1],16385);break;}usleep(10000);
            }
            if($exit!==0||strlen($out)>16384)throw new RuntimeException('LOCAL_WORKER_NOT_CONFIRMED');
            $r=json_decode(trim($out),true,16,JSON_THROW_ON_ERROR);if(!is_array($r))throw new RuntimeException('LOCAL_WORKER_RESPONSE');return $r;
        }finally{
            foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);
            $s=proc_get_status($p);if($s['running'])proc_terminate($p); // ONLY the child created here.
            proc_close($p);
        }
    }
}
