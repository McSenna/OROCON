<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
require_once __DIR__.'/Phase7cDiagnostic.php';

/** Frozen, read-only exceptions for the documented 2026-10-20 reconciliation.
 * No SQL, writes, transport, authority or cleanup operation exists here.
 */
final class Phase7cReconciliation
{
    public const RUN='011683ecc624460ebb9cfec4ba2ad186';
    public const REGRESSION='44904e18ba9bbc6f36b07e9113a17635c21b9668c1c78aa508e9d7836af7d9e0';
    public const LATEST='882bc67e6b1ae2113f3af5a3d75ce09f87b2160e89c8158a5bc485008d280a03';
    private const SESSION_KEY='952ad1eb9cc81ba2d55ce578018529ab664c6c2c47a51d4bcb6a8ce17cfb7009';
    private array $regression;
    private array $latest;

    private static function refuse(): never { throw new RuntimeException('Reconciliation evidence mismatch; stop.'); }
    public static function decodeAnchor(string $bytes,string $name): array {
        $expected=match($name){'regression'=>self::REGRESSION,'latest'=>self::LATEST,default=>null};
        if ($expected===null || !hash_equals($expected,hash('sha256',$bytes))) self::refuse();
        $data=json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($data['tables']??null) || !is_array($data['files']??null)) self::refuse();
        return $data;
    }
    public static function knownAnchor(string $hash): bool { return in_array($hash,[self::REGRESSION,self::LATEST],true); }
    /** Pinned reconciliation is distinct from a caller's generic snapshot comparison. */
    public static function observerFiles(string $mode,string $anchor,array $before,array $actual,callable $pinned): bool {
        Phase7cDiagnostic::at('observer_anchor');
        if ($mode==='check') {
            if (!self::knownAnchor($anchor)) self::refuse();
            $pinned(); // Mandatory even if an older file map has been restored exactly.
            return true;
        }
        if ($mode!=='snapshot-check') self::refuse();
        ksort($before);ksort($actual);if($before!==$actual)self::refuse();
        return false;
    }
    private static function pathKey(string $path): string {
        if (str_contains($path,"\0")) self::refuse();
        $path=str_replace('\\','/',$path);
        if(str_starts_with($path,'//') || (!str_starts_with($path,'/') && !preg_match('~^[A-Za-z]:/~D',$path))) self::refuse();
        foreach(explode('/',$path) as $part) if($part==='.' || $part==='..') self::refuse();
        $path=preg_replace('~/+~','/',$path);
        if($path!=='/' && !preg_match('~^[A-Za-z]:/$~D',$path))$path=rtrim($path,'/');
        return preg_match('~^[A-Za-z]:/~D',$path)?strtolower($path):$path;
    }
    private static function physicalPath(string $path): string {
        $stat=@lstat($path);$real=realpath($path);
        if($stat===false || $real===false)self::refuse();
        return self::assertPhysicalIdentity($path,$real,is_link($path),(int)$stat['mode']);
    }
    public static function assertPhysicalIdentity(string $path,string $resolved,bool $isLink,int $mode): string {
        if($isLink || (($mode&0170000)===0120000) || self::pathKey($resolved)!==self::pathKey($path))self::refuse();
        return $resolved;
    }
    public static function canonicalDirectory(string $root,string $expected): string {
        Phase7cDiagnostic::at('upload_root');
        if(self::pathKey($root)!==self::pathKey($expected))self::refuse();
        $canonical=self::physicalPath($root);
        if(!is_dir($canonical))self::refuse();
        // Inspect ancestors too: a canonical leaf must not conceal a junction/link parent.
        for($p=$canonical;;$p=dirname($p)){
            self::physicalPath($p);if(dirname($p)===$p)break;
        }
        return $canonical;
    }
    public static function readAnchorFile(string $path,string $name): array {
        Phase7cDiagnostic::at('anchor_loading');
        self::physicalPath($path);
        for($p=dirname($path);;$p=dirname($p)){self::physicalPath($p);if(dirname($p)===$p)break;}
        if(!is_file($path))self::refuse();$bytes=@file_get_contents($path);if($bytes===false)self::refuse();
        return self::decodeAnchor($bytes,$name);
    }
    public static function load(): self {
        Phase7cDiagnostic::at('anchor_loading');
        $self=new self();
        foreach(['regression'=>'cc88744c4a56a75c','latest'=>'182567123e8193ed'] as $name=>$id){
            $dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect_phase7c_live_'.$id;
            $path=$dir.DIRECTORY_SEPARATOR.'baseline.json';
            $self->$name=self::readAnchorFile($path,$name);
        }
        // Confirm the anchors themselves describe exactly the documented later history.
        Phase7cDiagnostic::at('anchor_composition');
        $base=$self->regression['tables'];$latest=$self->latest['tables'];
        if (array_keys($base)!==array_keys($latest)) self::refuse();
        foreach($base as $t=>$items){
            foreach($items as $id=>$hash) if (($latest[$t][$id]??null)!==$hash) self::refuse();
            $extra=array_keys(array_diff_key($latest[$t],$items));sort($extra,SORT_NUMERIC);
            if ($extra!==($t==='rate_limit_events'?range(6433,6452):[])) self::refuse();
        }
        return $self;
    }
    public static function rowHash(array $row): string { ksort($row);return hash('sha256',serialize($row)); }
    public static function rateAllowed(array $row,array $expected): bool {
        $id=$row['id']??null;
        return (is_int($id) || (is_string($id) && preg_match('/^[1-9][0-9]*$/D',$id)))
            && (int)$id>=6433 && (int)$id<=6452 && isset($expected[$id])
            && in_array($row['scope']??null,['registration_submit','registration_email'],true)
            && hash_equals($expected[$id],self::rowHash($row));
    }
    public function permitsRate(array $row): bool {
        return self::rateAllowed($row,$this->latest['tables']['rate_limit_events']);
    }
    public static function assertTableHashes(array $expected,array $actual): void {
        foreach($expected as &$items) ksort($items,SORT_NUMERIC);unset($items);ksort($expected);
        foreach($actual as &$items) ksort($items,SORT_NUMERIC);unset($items);ksort($actual);
        if ($expected!==$actual) self::refuse();
    }
    public function assertRows(array $rows): void {
        Phase7cDiagnostic::at('reconciled_rows');
        $hashes=[];foreach($rows as $table=>$items){$hashes[$table]=[];foreach($items as $id=>$row)$hashes[$table][$id]=self::rowHash($row);}
        self::assertTableHashes($this->latest['tables'],$hashes);
        self::assertOwnedAbsent($rows);
    }
    public static function assertOwnedAbsent(array $rows): void {
        Phase7cDiagnostic::at('fixture_absence');
        // Explicit receipt-owned absence, in addition to the complete snapshot comparison.
        foreach(range(1515,1521) as $id) if(isset($rows['residents'][$id])) self::refuse();
        if(isset($rows['users'][4628]) || isset($rows['registration_email_otps'][696])) self::refuse();
    }
    /** Pure policy: no exceptions except exact content/size/prefix-bound evidence. */
    public static function assertFileDelta(array $before,array $actual,array $logs,array $session,callable $read): void {
        $expected=$before;
        foreach($logs as $key=>$rule){
            if (($before[$key]??null)!==$rule['before']) self::refuse();
            $bytes=$read($key);
            if (!is_string($bytes) || strlen($bytes)!==$rule['size'] || !hash_equals($rule['after'],hash('sha256',$bytes))
                || $rule['prefix_size']>strlen($bytes) || !hash_equals($rule['before'],hash('sha256',substr($bytes,0,$rule['prefix_size'])))) self::refuse();
            $expected[$key]=$rule['after'];
        }
        if (isset($before[$session['key']])) self::refuse();
        $bytes=$read($session['key']);
        if (!is_string($bytes) || strlen($bytes)!==$session['size'] || !hash_equals($session['hash'],hash('sha256',$bytes))
            || !preg_match('/^csrf_token[|]s:64:"[a-f0-9]{64}";$/D',$bytes)) self::refuse();
        $expected[$session['key']]=$session['hash'];ksort($expected);ksort($actual);
        if ($expected!==$actual) self::refuse();
    }
    public function assertFiles(array $before,array $actual,callable $read): void {
        Phase7cDiagnostic::at('reconciled_files');
        $a=$before;$b=$this->regression['files'];$c=$this->latest['files'];ksort($a);ksort($b);ksort($c);
        if($a!==$b && $a!==$c) self::refuse();
        $prefix='\\phase6b_operator_'.self::RUN.'\\';
        $web=hash('sha256',$prefix.'web.stdout.log');$api=hash('sha256',$prefix.'api.stderr.log');
        $logs=[
            $web=>['before'=>$before[$web]??null,'prefix_size'=>$a===$b?143:337,'size'=>337,'after'=>'2ae05ef02d8d5c677d94f6405123973c736c670ba12804648a5db987689b22ec'],
            $api=>['before'=>'f8490a79b937da535d15f32dd9d9c72eb1a1590fe34cd1368cb78ca685b75c6e','prefix_size'=>11213,'size'=>12449,'after'=>'67ad7725c9495dbe727f48d5392902e182aaca974eb571358cc293a596d56fc1'],
        ];
        self::assertFileDelta($before,$actual,$logs,['key'=>self::SESSION_KEY,'size'=>83,'hash'=>'2c2c94d969ad933245f597ad8a77d81143f5c73189ee1e12a3fae3b860ef21c7'],$read);
    }
    public static function scan(string $root): array {
        Phase7cDiagnostic::at('upload_root');
        $root=self::canonicalDirectory($root,dirname(__DIR__,2).'/uploads_func_test');
        Phase7cDiagnostic::at('upload_scan');
        $hashes=[];$paths=[];
        foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $file){
            self::physicalPath($file->getPathname());if(!$file->isFile())continue;
            $key=hash('sha256',substr($file->getPathname(),strlen($root)));$hash=hash_file('sha256',$file->getPathname());
            if($hash===false) self::refuse();$hashes[$key]=$hash;$paths[$key]=$file->getPathname();
        }ksort($hashes);return [$hashes,$paths];
    }
    public function verifyFiles(string $root,array $before): void {
        [$hashes,$paths]=self::scan($root);
        $this->assertFiles($before,$hashes,static fn(string $key)=>isset($paths[$key])?file_get_contents($paths[$key]):false);
    }
    public function originalFiles(): array { return $this->regression['files']; }
}
