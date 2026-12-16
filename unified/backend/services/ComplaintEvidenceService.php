<?php
declare(strict_types=1);
require_once __DIR__ . '/../helpers/paths.php';
require_once __DIR__ . '/ComplaintWorkflowException.php';
require_once __DIR__ . '/ImageDecoderCommand.php';

final class ComplaintEvidenceService
{
    public const MAX_BYTES=5242880;
    private ?string $ownedPath=null;
    public readonly ?string $reference;
    private function __construct(?string $reference,?string $path=null) { $this->reference=$reference; $this->ownedPath=$path; }
    public static function inspect(?array $file): ?array {
        if ($file===null) return null;
        foreach (['error','name','tmp_name','size'] as $key) if (!isset($file[$key]) || is_array($file[$key])) throw new ComplaintWorkflowException('Attach one supported image.');
        if ((int)$file['error']===UPLOAD_ERR_NO_FILE) return null;
        if (in_array((int)$file['error'],[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)) throw new ComplaintWorkflowException('Photo must be 5 MiB or smaller.',413);
        if ((int)$file['error']!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) throw new ComplaintWorkflowException('Photo upload was incomplete. Please select it again.');
        $size=filesize($file['tmp_name']);
        if ($size===false || $size<1) throw new ComplaintWorkflowException('Photo is empty.');
        if ($size>self::MAX_BYTES) throw new ComplaintWorkflowException('Photo must be 5 MiB or smaller.',413);
        $name=(string)$file['name']; $originalPath=$file['full_path']??$name;
        if (!is_string($originalPath) || preg_match('/[\/\\\\:\x00-\x1f]/',$originalPath) || str_contains($originalPath,'..') || preg_match('/\.(php[0-9]*|phtml|phar|cgi|exe|html|svg)(\.|$)/i',$name)) throw new ComplaintWorkflowException('Unsupported photo filename.');
        $bytes=file_get_contents($file['tmp_name']);
        if ($bytes===false || strlen($bytes)!==$size) throw new ComplaintWorkflowException('Invalid photo content.');
        return self::content($bytes,$name);
    }
    /** Pure content checks shared by real upload inspection and synthetic tests.
     * Passing these checks is not a substitute for store()'s full image decoder. */
    public static function content(string $bytes,string $name):array {
        if($bytes===''||strlen($bytes)>self::MAX_BYTES)throw new ComplaintWorkflowException('Photo must contain 1 byte to 5 MiB.',413);
        if(preg_match('/[\/\\\\:\x00-\x1f]/',$name)||str_contains($name,'..')||preg_match('/\.(php[0-9]*|phtml|phar|cgi|exe|html|svg)(\.|$)/i',$name))throw new ComplaintWorkflowException('Unsupported photo filename.');
        $mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);$extension=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        if (($mime==='image/jpeg' && !in_array($extension,['jpg','jpeg'],true)) || ($mime==='image/png' && $extension!=='png') || !in_array($mime,['image/jpeg','image/png'],true)) throw new ComplaintWorkflowException('Attach a JPEG or PNG photo with a matching file extension.');
        if(preg_match('/<\?(?:php|=)/i',$bytes))throw new ComplaintWorkflowException('Invalid photo content.');
        return ['bytes'=>$bytes,'mime'=>$mime,'extension'=>$mime==='image/png'?'png':'jpg','hash'=>hash('sha256',$bytes)];
    }
    public static function store(?array $inspected): self {
        if ($inspected===null) return new self(null);
        $cmd=ImageDecoderCommand::forRuntime();
        if ($cmd===null) throw new ComplaintWorkflowException('Photo validation is unavailable. Please retry later.',503);
        $process=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if (!is_resource($process)) throw new ComplaintWorkflowException('Photo validation is unavailable. Please retry later.',503);
        try {
            $offset=0; $bytes=$inspected['bytes'];
            while ($offset<strlen($bytes)) { $n=fwrite($pipes[0],substr($bytes,$offset)); if (!$n) throw new RuntimeException('Image decoder input failed.'); $offset+=$n; }
            fclose($pipes[0]); $normalized=stream_get_contents($pipes[1],self::MAX_BYTES+1); $diagnostics=stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($process); $process=null;
            if ($code!==0 || $normalized==='' || strlen($normalized)>self::MAX_BYTES) throw new ComplaintWorkflowException('Photo is malformed, truncated or exceeds image limits. Select another JPEG or PNG.');
        } finally { foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe); if (is_resource($process)) proc_close($process); }
        $root=realpath(oroconnect_uploads_root());
        if ($root===false || !is_file($root . '/.htaccess')) throw new ComplaintWorkflowException('Evidence storage is unavailable.',503);
        $directory=$root . '/complaint_evidence';
        if (!is_dir($directory) && !mkdir($directory,0700) && !is_dir($directory)) throw new ComplaintWorkflowException('Evidence storage is unavailable.',503);
        if (is_link($directory) || realpath($directory)!==$root . DIRECTORY_SEPARATOR . 'complaint_evidence') throw new ComplaintWorkflowException('Evidence storage is unavailable.',503);
        for ($i=0;$i<3;$i++) {
            $name=bin2hex(random_bytes(32)) . '.' . $inspected['extension']; $path=$directory . '/' . $name;
            $handle=@fopen($path,'x+b'); if ($handle===false) continue;
            $stored=new self('complaint_evidence/' . $name,$path);
            try { $offset=0; while ($offset<strlen($normalized)) { $n=fwrite($handle,substr($normalized,$offset)); if (!$n) throw new RuntimeException('Evidence write failed.'); $offset+=$n; } fflush($handle); }
            catch (Throwable $e) { fclose($handle); $stored->discard(); throw $e; }
            fclose($handle); return $stored;
        }
        throw new ComplaintWorkflowException('Evidence storage is unavailable. Please retry.',503);
    }
    public function retain(): void { $this->ownedPath=null; }
    public function discard(): void {
        if ($this->ownedPath===null) return;
        // Only the exact new path this object exclusively created, never a DB/legacy reference.
        if (is_file($this->ownedPath) && !is_link($this->ownedPath)) unlink($this->ownedPath);
        $this->ownedPath=null;
    }
    public static function resolve(string $reference): array {
        if (preg_match('#^complaint_evidence/[a-f0-9]{64}\.(jpg|png)$#D',$reference)) { $relative=$reference; $subdirectory='complaint_evidence'; }
        elseif (preg_match('#^uploads/([^/\\\\\x00-\x1f:]+)$#D',$reference,$match) && !str_contains($match[1],'..')) { $relative=$match[1]; $subdirectory=''; }
        else throw new ComplaintWorkflowException('Evidence is unavailable.',404);
        $root=realpath(oroconnect_uploads_root()); $full=$root===false?false:realpath($root . '/' . $relative);
        $expected=$root===false?'':$root . ($subdirectory===''?'':DIRECTORY_SEPARATOR . $subdirectory);
        if ($root===false || $full===false || !is_file($full) || is_link($root . '/' . $relative) || strcasecmp(dirname($full),$expected)!==0 || !str_starts_with(strtolower($full),strtolower($root . DIRECTORY_SEPARATOR))) throw new ComplaintWorkflowException('Evidence is unavailable.',404);
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($full);
        if (!in_array($mime,['image/jpeg','image/png'],true)) throw new ComplaintWorkflowException('Evidence is unavailable.',404);
        return ['path'=>$full,'mime'=>$mime];
    }
    public static function cleanTemporary(?array $file): void {
        $tmp=$file['tmp_name']??null;
        if (is_string($tmp) && is_uploaded_file($tmp)) unlink($tmp);
    }
}
