<?php
declare(strict_types=1);
require_once __DIR__ . '/ComplaintEvidenceService.php';
require_once __DIR__ . '/IdentityUploadException.php';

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
    public static function store(array $image,string $bucket): self {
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
            $handle=@fopen($path,'x+b'); if ($handle===false) { continue; }
            $owned=new self('uploads/' . $bucket . '/' . $name,$path,hash('sha256',$validated));
            try {
                $offset=0; while ($offset<strlen($validated)) { $n=static::writeChunk($handle,substr($validated,$offset)); if (!$n) { throw new RuntimeException('Image write failed.'); } $offset+=$n; }
                if (!@fflush($handle)) { throw new RuntimeException('Image write failed.'); }
                fclose($handle); return $owned;
            } catch (Throwable $e) {
                if (is_resource($handle)) { fclose($handle); }
                $owned->digest=hash('sha256',substr($validated,0,$offset));
                $owned->discard(); throw new IdentityUploadException('Could not store image.',503);
            }
        }
        throw new IdentityUploadException('Could not store image.',503);
    }
    public function retain(): void { $this->ownedPath=null; }
    public function discard(): void {
        if ($this->ownedPath===null) { return; }
        $path=$this->ownedPath; $this->ownedPath=null;
        // Exact canonical directory, exclusive creation and content ownership.
        $bucket=basename(dirname($path));
        try { $dir=self::directory($bucket,false); }
        catch (Throwable $e) { error_log('[identity image] Cleanup deferred.'); return; }
        if (dirname($path)===$dir && !is_link($path) && is_file($path) && hash_equals($this->digest,(string)hash_file('sha256',$path))) { @unlink($path); }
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
