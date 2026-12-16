<?php
declare(strict_types=1);
require_once __DIR__ . '/ComplaintEvidenceService.php';
require_once __DIR__ . '/IdentityUploadException.php';
require_once __DIR__ . '/IdentityEvidenceCipher.php';

/** Operation-owned image storage; database references never authorize deletion. */
class IdentityUploadService
{
    private ?string $ownedPath;
    private function __construct(public readonly string $reference,string $path,private string $digest) { $this->ownedPath=$path; }
    protected static function writeChunk($handle,string $bytes): int|false { return @fwrite($handle,$bytes); }
    public static function validateFileEnvelope(array $file,int $maxBytes): void {
        if ($file === []) throw new IdentityUploadException('An image is required. Please select a photo.');
        foreach (['error','name','tmp_name','size'] as $key) {
            if (!isset($file[$key]) || !is_scalar($file[$key])) { throw new IdentityUploadException('Select one supported image.'); }
        }
        if (!is_string($file['name']) || !is_string($file['tmp_name']) || !is_numeric($file['error']) || !is_numeric($file['size'])) throw new IdentityUploadException('Select one supported image.');
        $error = (int) $file['error'];
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new IdentityUploadException('Image is too large. Please select a smaller photo.', 413);
        if (in_array($error, [UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION], true)) throw new IdentityUploadException('Image upload storage is temporarily unavailable. Please retry later.', 503);
        if ($error === UPLOAD_ERR_NO_FILE) throw new IdentityUploadException('An image is required. Please select a photo.');
        if ($error !== UPLOAD_ERR_OK) throw new IdentityUploadException('Image upload was incomplete. Please select it again.');
        if ((float) $file['size'] > $maxBytes) throw new IdentityUploadException('Image is too large. Please select a smaller photo.', 413);
        if ((float) $file['size'] < 1) throw new IdentityUploadException('Image is empty. Please select another photo.');
    }
    public static function inspect(array $file,int $maxBytes,bool $allowWebp=false): array {
        self::validateFileEnvelope($file, $maxBytes);
        if (!is_uploaded_file((string)$file['tmp_name'])) { throw new IdentityUploadException('Image upload was incomplete. Please select it again.'); }
        $size=@filesize((string)$file['tmp_name']);
        if ($size!==false && $size>$maxBytes) throw new IdentityUploadException('Image is too large. Please select a smaller photo.', 413);
        if ($size===false || $size<1) { throw new IdentityUploadException('Image is empty or unreadable. Please select another photo.'); }
        if (!class_exists('finfo')) throw new IdentityUploadException('Image validation is temporarily unavailable.', 503);
        $mime=@(new finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']);
        if ($mime===false) { throw new IdentityUploadException('Invalid image content.'); }
        if ($mime!=='image/webp' || !$allowWebp) {
            try { $image=ComplaintEvidenceService::inspect($file); }
            catch (ComplaintWorkflowException $e) { throw new IdentityUploadException('Select a valid JPEG or PNG image within the upload limits.'); }
            if ($image===null) { throw new IdentityUploadException('Image upload is required.'); }
        } else {
            $name=$file['full_path']??$file['name'];
            if (!is_string($name) || preg_match('/[\/\\\\:\x00-\x1f]/',$name) || str_contains($name,'..')
                || strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='webp') { throw new IdentityUploadException('Unsupported image filename.'); }
            $bytes=file_get_contents((string)$file['tmp_name']);
            if ($bytes===false || strlen($bytes)!==$size || preg_match('/<\?(?:php|=)/i',$bytes)) { throw new IdentityUploadException('Invalid image content.'); }
            $image=['bytes'=>$bytes,'mime'=>'image/webp','extension'=>'webp','hash'=>hash('sha256',$bytes)];
        }
        return $image+['allow_webp'=>$allowWebp];
    }
    private static function root(): string {
        try { $configured=oroconnect_uploads_root(); }
        catch (RuntimeException $e) { throw new IdentityUploadException('Protected image storage unavailable.',503); }
        $root=realpath($configured);
        if ($root===false || is_link($configured) || !is_file($root . '/.htaccess')) { throw new IdentityUploadException('Protected image storage unavailable.',503); }
        return $root;
    }
    private static function directory(string $bucket,bool $create): string {
        if (!in_array($bucket,['face_verify','id_verify','ids','profile_photos'],true)) { throw new IdentityUploadException('Invalid image storage scope.',503); }
        $root=self::root(); $directory=$root . DIRECTORY_SEPARATOR . $bucket;
        if ($create && !is_dir($directory) && !@mkdir($directory,0700) && !is_dir($directory)) { throw new IdentityUploadException('Protected image storage unavailable.',503); }
        if (is_link($directory) || realpath($directory)!==$directory) { throw new IdentityUploadException('Protected image storage unavailable.',503); }
        return $directory;
    }
    public static function store(array $image,string $bucket,?IdentityEvidenceCipher $cipher=null,array $serverBinding=[]): self {
        if (!in_array($image['extension']??null,['jpg','png','webp'],true) || !is_string($image['bytes']??null)
            || strlen($image['bytes'])<1 || strlen($image['bytes'])>5242880) { throw new IdentityUploadException('Invalid image content.'); }
        $cmd=ImageDecoderCommand::forRuntime(!empty($image['allow_webp'])?'--profile-original':'--identity-original');
        if ($cmd===null) { throw new IdentityUploadException('Image validation unavailable.',503); }
        $p=@proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if (!is_resource($p)) { throw new IdentityUploadException('Image validation unavailable.',503); }
        try {
            $offset=0; while ($offset<strlen($image['bytes'])) { $n=@fwrite($pipes[0],substr($image['bytes'],$offset)); if (!$n) { throw new IdentityUploadException('Image validation unavailable.',503); } $offset+=$n; }
            fclose($pipes[0]); $validated=stream_get_contents($pipes[1],5242881); stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($p); $p=null;
            if ($code===2) throw new IdentityUploadException('Image is malformed or exceeds the permitted dimensions.');
            if ($code!==0 || !is_string($validated) || $validated === '') throw new IdentityUploadException('Image validation is temporarily unavailable.', 503);
            $info=@getimagesizefromstring($validated);
            $type=['jpg'=>IMAGETYPE_JPEG,'png'=>IMAGETYPE_PNG,'webp'=>IMAGETYPE_WEBP][$image['extension']];
            if ($validated!==$image['bytes'] || !$info || $info[2]!==$type) { throw new IdentityUploadException('Image is malformed or exceeds the permitted dimensions.'); }
        } finally { foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } } if (is_resource($p)) { proc_close($p); } }
        $dir=self::directory($bucket,true);
        for ($i=0;$i<3;$i++) {
            $name=bin2hex(random_bytes(32)) . '.' . $image['extension']; $path=$dir . DIRECTORY_SEPARATOR . $name;
            $reference='uploads/'.$bucket.'/'.$name;
            $storedBytes=$cipher===null?$validated:$cipher->seal($validated,$reference,$serverBinding);
            $handle=@fopen($path,'x+b'); if ($handle===false) { continue; }
            $owned=new self($reference,$path,hash('sha256',$storedBytes));$offset=0;
            try {
                if(PHP_OS_FAMILY!=='Windows'&&!chmod($path,0600))throw new RuntimeException('Image permissions unavailable.');
                while ($offset<strlen($storedBytes)) { $n=static::writeChunk($handle,substr($storedBytes,$offset)); if (!$n) { throw new RuntimeException('Image write failed.'); } $offset+=$n; }
                if (!@fflush($handle)) { throw new RuntimeException('Image write failed.'); }
                fclose($handle); return $owned;
            } catch (Throwable $e) {
                if (is_resource($handle)) { fclose($handle); }
                $owned->digest=hash('sha256',substr($storedBytes,0,$offset));
                $owned->discard(); throw new IdentityUploadException('Could not store image.',503);
            }
        }
        throw new IdentityUploadException('Could not store image.',503);
    }
    public function retain(): void { $this->ownedPath=null; }
    public static function readEncrypted(string $reference,IdentityEvidenceCipher $cipher,array $serverBinding): string {
        if(!preg_match('~^uploads/id_verify/([a-f0-9]{64}\.(?:jpg|png))$~D',$reference,$m))throw new RuntimeException('IDENTITY_REFERENCE_INVALID');
        $dir=self::directory('id_verify',false);$path=$dir.DIRECTORY_SEPARATOR.$m[1];
        if(is_link($path)||realpath($path)!==$path||!is_file($path))throw new RuntimeException('IDENTITY_STORAGE_UNAVAILABLE');
        $f=fopen($path,'rb');if(!$f)throw new RuntimeException('IDENTITY_STORAGE_UNAVAILABLE');
        try{$before=fstat($f);$body=stream_get_contents($f,5340001);$after=fstat($f);
            if(!self::sameFileSnapshot($before,$after)||!is_string($body)||strlen($body)!==$before['size']||strlen($body)>5340000)throw new RuntimeException('IDENTITY_STORAGE_CHANGED');
        }finally{fclose($f);}
        return $cipher->open($body,$reference,$serverBinding);
    }
    /** Internal immutable-row reader shared by OCR, review, submit and approval.
     * Encryption changes on-disk MIME/length/digest; compare the AUTHENTICATED
     * plaintext to the original immutable evidence row, never ciphertext to JPEG.
     * This method does not authorize ownership; callers must hold their owned row.
     */
    public static function verifiedEvidence(array $row,array $binding,?IdentityEvidenceCipher $cipher=null): string {
        require_once __DIR__.'/RegistrationRecoveryRuntime.php';
        RegistrationRecoveryRuntime::assertReadable($row,$binding);
        // A restored encrypted file must not revive a retained deletion tombstone.
        // Full database-backup restore still needs the custodian's current external
        // tombstone journal; restoring an old DB can otherwise lose the tombstone.
        if(array_key_exists('retention_state',$row)&&!in_array($row['retention_state'],['retained','held'],true))
            throw new RuntimeException('IDENTITY_EVIDENCE_NOT_RETAINED');
        if($cipher===null && defined('OROCONNECT_UNIFIED_ACTIVE') && OROCONNECT_UNIFIED_ACTIVE===true)
            throw new RuntimeException('IDENTITY_ENCRYPTION_REQUIRED');
        if(!is_string($row['storage_reference']??null)||!is_string($row['content_sha256']??null)
            ||strlen($row['content_sha256'])!==32||!in_array($row['mime']??null,['image/jpeg','image/png'],true)
            ||!is_numeric($row['byte_count']??null)||(int)$row['byte_count']<1||(int)$row['byte_count']>4000000)
            throw new RuntimeException('IDENTITY_EVIDENCE_INVALID');
        if($cipher!==null)$bytes=self::readEncrypted($row['storage_reference'],$cipher,$binding);
        else {
            $file=self::resolve($row['storage_reference'],'id_verify');
            if(!$file)throw new RuntimeException('IDENTITY_EVIDENCE_UNAVAILABLE');
            $handle=fopen($file['path'],'rb');if(!$handle)throw new RuntimeException('IDENTITY_EVIDENCE_UNAVAILABLE');
            try{$before=fstat($handle);$bytes=stream_get_contents($handle,4000001);$after=fstat($handle);
                if(!self::sameFileSnapshot($before,$after))throw new RuntimeException('IDENTITY_EVIDENCE_CHANGED');
            }finally{fclose($handle);}
        }
        if(!is_string($bytes)||strlen($bytes)!==(int)$row['byte_count']
            ||!hash_equals(bin2hex($row['content_sha256']),hash('sha256',$bytes))
            ||(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes)!==$row['mime'])
            throw new RuntimeException('IDENTITY_EVIDENCE_CHANGED');
        return $bytes;
    }
    /** Reading can itself update access time. Keep identity/content/custody guards
     * stable without treating that permitted read effect as content mutation.
     * Authenticated encryption and the immutable plaintext digest remain required.
     */
    private static function sameFileSnapshot(array|false $before,array|false $after):bool {
        if(!is_array($before)||!is_array($after))return false;
        foreach(['dev','ino','mode','nlink','uid','gid','size','mtime','ctime']as $key)
            if(!array_key_exists($key,$before)||!array_key_exists($key,$after)||$before[$key]!==$after[$key])return false;
        return true;
    }
    public function discard(): bool {
        if ($this->ownedPath===null) { return false; }
        $path=$this->ownedPath; $this->ownedPath=null;
        // Exact canonical directory, exclusive creation and content ownership.
        $bucket=basename(dirname($path));
        try { $dir=self::directory($bucket,false); }
        catch (Throwable $e) { error_log('[identity image] Cleanup deferred.'); return false; }
        if (dirname($path)===$dir && !is_link($path) && is_file($path) && hash_equals($this->digest,(string)hash_file('sha256',$path))) { return @unlink($path); }
        return false;
    }
    public static function resolve(string $reference,string $bucket): ?array {
        if (!preg_match('#\Auploads/' . preg_quote($bucket,'#') . '/([a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp))\z#D',$reference,$m)) { return null; }
        if ($bucket!=='profile_photos' && $m[2]==='webp') { return null; }
        try { $dir=self::directory($bucket,false); } catch (Throwable $e) { return null; }
        $path=$dir . DIRECTORY_SEPARATOR . $m[1]; $full=realpath($path);
        if ($full===false || is_link($path) || dirname($full)!==$dir || !is_file($full) || !is_readable($full)) { return null; }
        $mime=@(new finfo(FILEINFO_MIME_TYPE))->file($full);
        $expected=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'][$m[2]];
        if ($mime!==$expected) { return null; }
        return ['path'=>$full,'mime'=>$mime];
    }
}
