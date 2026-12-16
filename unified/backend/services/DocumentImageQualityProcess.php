<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentImageQuality.php';
require_once __DIR__.'/ImageDecoderCommand.php';

/** Reuses the fixed GD decoder and private tmpfile subprocess pattern. No shell,
 * uploaded paths, network or persistent plaintext. Hard parent wall deadline.
 */
final class DocumentImageQualityProcess
{
    public static function assess(#[SensitiveParameter]string $bytes,array $policy):array
    {
        DocumentImageQuality::validatePolicy($policy);
        if(strlen($bytes)>4000000)throw new RuntimeException('INTAKE_IMAGE_INVALID');
        $command=ImageDecoderCommand::forRuntime('--document-quality');
        if(!$command)throw new RuntimeException('INTAKE_QUALITY_UNAVAILABLE');
        $command[]=base64_encode(json_encode($policy,JSON_THROW_ON_ERROR));
        $files=[];$process=null;$running=false;$exit=-1;$deadline=hrtime(true)+12000000000;
        try{
            for($i=0;$i<3;$i++){
                $files[$i]=tmpfile();if(!$files[$i])throw new RuntimeException();
                if(PHP_OS_FAMILY!=='Windows'&&!chmod(stream_get_meta_data($files[$i])['uri'],0600))throw new RuntimeException();
            }
            if(fwrite($files[0],$bytes)!==strlen($bytes)||!rewind($files[0]))throw new RuntimeException();
            $process=proc_open($command,$files,$pipes,null,null,['bypass_shell'=>true]);
            if(!is_resource($process))throw new RuntimeException();$running=true;
            do{
                if(hrtime(true)>=$deadline||fstat($files[1])['size']>8192||fstat($files[2])['size']>16384)throw new RuntimeException();
                $status=proc_get_status($process);$running=$status['running'];
                if(!$running){$exit=$status['exitcode'];break;}usleep(10000);
            }while(true);
            rewind($files[1]);$body=stream_get_contents($files[1],8193);
            if($exit!==0||strlen($body)>8192)throw new RuntimeException();
            $v=json_decode($body,true,8,JSON_THROW_ON_ERROR);
            if(($v['detector']??null)!==DocumentImageQuality::VERSION||($v['content_sha256']??null)!==hash('sha256',$bytes)
                ||($v['policy_sha256']??null)!==hash('sha256',json_encode($policy,JSON_THROW_ON_ERROR)))throw new RuntimeException();
            return $v;
        }catch(Throwable){throw new RuntimeException('INTAKE_QUALITY_UNAVAILABLE');}
        finally{
            if(is_resource($process)){if($running)proc_terminate($process,9);proc_close($process);}
            foreach($files as $f)if(is_resource($f))fclose($f);
        }
    }
}
