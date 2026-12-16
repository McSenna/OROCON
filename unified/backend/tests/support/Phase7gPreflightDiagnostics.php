<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}

/** Pure allowlisted diagnostics; never accepts or emits exception messages. */
final class Phase7gPreflightDiagnostics
{
    private const ARTIFACTS=[
        '/phase7fr-recovery-result.json'=>'recovery_result',
        '/phase7fr-recovery.jsonl'=>'recovery_journal',
        '/phase7d-active.lock.completed'=>'lease_archive',
    ];
    private const CODES=[
        'PREFLIGHT_ARGUMENTS_INVALID'=>['invocation',['arguments'],'The preflight invocation was invalid.'],
        'HISTORICAL_EVIDENCE_INVALID'=>['evidence',['historical_recovery'],'Pinned recovery evidence could not be verified.'],
        'HISTORICAL_EVIDENCE_MISSING'=>['evidence',['historical_recovery'],'A required pinned recovery artifact is missing.'],
        'HISTORICAL_EVIDENCE_NOT_REGULAR'=>['evidence',['historical_recovery'],'A pinned recovery artifact is not a regular file.'],
        'HISTORICAL_EVIDENCE_LINK_REJECTED'=>['evidence',['historical_recovery'],'A pinned recovery artifact or path component is a link or alias.'],
        'HISTORICAL_EVIDENCE_ACCESS_DENIED'=>['evidence',['historical_recovery'],'A pinned recovery artifact could not be read.'],
        'HISTORICAL_EVIDENCE_HASH_MISMATCH'=>['evidence',['historical_recovery'],'A pinned recovery artifact hash did not match.'],
        'HISTORICAL_EVIDENCE_UNKNOWN'=>['evidence',['historical_recovery'],'A pinned recovery artifact could not be safely inspected.'],
        'HISTORICAL_MANIFEST_INVALID'=>['evidence',['historical_recovery'],'Pinned historical recovery contents did not satisfy the manifest.'],
        'DATABASE_METADATA_UNAVAILABLE'=>['database_metadata',['database_metadata'],'Required database metadata checks did not pass.'],
        'LEASE_CONFLICT'=>['lease',['active_lease','current_baseline'],'A conflicting or unexpected lease was found.'],
        'DATABASE_IDENTITY_OR_SCHEMA_MISMATCH'=>['database_identity',['schema_identity'],'The isolated database identity or schema did not match.'],
        'BASELINE_READ_FAILED'=>['baseline',['current_baseline'],'The current preservation baseline could not be read.'],
        'ROW_MANIFEST_MISMATCH'=>['baseline',['current_baseline'],'The functional row manifest differs from the approved baseline.'],
        'FILE_MANIFEST_MISMATCH'=>['baseline',['current_baseline'],'The upload file manifest differs from the approved baseline.'],
        'RATE_CAPACITY_INSUFFICIENT'=>['rate_limit',['current_baseline'],'Natural registration capacity is below the required minimum.'],
    ];

    public static function artifactIdForPath(string $relative):?string
    {
        return self::ARTIFACTS[$relative]??null;
    }

    /** Classify only affirmative, allowlisted filesystem observations. Unknown is the safe default. */
    public static function classifyArtifactObservation(array $o):?string
    {
        if(($o['directory_listed']??null)!==true)return 'HISTORICAL_EVIDENCE_UNKNOWN';
        if(($o['present']??null)===false)return 'HISTORICAL_EVIDENCE_MISSING';
        if(($o['present']??null)!==true)return 'HISTORICAL_EVIDENCE_UNKNOWN';
        if(!array_key_exists('link',$o))return null;
        if($o['link']===true)return 'HISTORICAL_EVIDENCE_LINK_REJECTED';
        if($o['link']!==false)return 'HISTORICAL_EVIDENCE_UNKNOWN';
        if(!array_key_exists('regular',$o))return null;
        if($o['regular']===false)return 'HISTORICAL_EVIDENCE_NOT_REGULAR';
        if($o['regular']!==true)return 'HISTORICAL_EVIDENCE_UNKNOWN';
        if(!array_key_exists('readable',$o))return null;
        if($o['readable']===false)return 'HISTORICAL_EVIDENCE_ACCESS_DENIED';
        if($o['readable']!==true)return 'HISTORICAL_EVIDENCE_UNKNOWN';
        if(!array_key_exists('hash_matches',$o))return null;
        if($o['hash_matches']===false)return 'HISTORICAL_EVIDENCE_HASH_MISMATCH';
        if($o['hash_matches']!==true)return 'HISTORICAL_EVIDENCE_UNKNOWN';
        return null;
    }

    private static function canonicalPathKey(string $path):string
    {
        $normalized=str_replace('\\','/',$path);
        if(!preg_match('~^[A-Za-z]:/~D',$normalized))return '';
        return strtolower(rtrim($normalized,'/'));
    }

    /** Read-only probe for one fixed pinned artifact. Returns a safe code, never a path or OS message. */
    public static function inspectPinnedArtifact(string $root,string $relative):?string
    {
        $id=self::artifactIdForPath($relative);
        $hashes=['recovery_result'=>'48cc9cb97c856aa691cbe540af2c1ced65e59188644eabd2dd3e5cb4e55cdb07',
            'recovery_journal'=>'0d82095f9d9a99fa53b262c960fa0c83a05b238683fc6e26f67e4d9232140beb',
            'lease_archive'=>'1c3534a92bcdb638a102469f20f3ac9653125ca2995d9446b69f054f571aeb28'];
        if($id===null)return 'HISTORICAL_EVIDENCE_UNKNOWN';
        $path=rtrim($root,'/\\').DIRECTORY_SEPARATOR.basename($relative);
        clearstatcache(true,$path);
        try{$entries=@scandir(dirname($path));}catch(Throwable $e){$entries=false;}
        $observation=['directory_listed'=>is_array($entries),'present'=>is_array($entries)?in_array(basename($path),$entries,true):null];
        $code=self::classifyArtifactObservation($observation);if($code!==null)return $code;
        clearstatcache(true,$path);
        try{$stat=@lstat($path);$link=@is_link($path);$real=@realpath($path);}catch(Throwable $e){return 'HISTORICAL_EVIDENCE_UNKNOWN';}
        if(!is_array($stat)||!is_string($real))return 'HISTORICAL_EVIDENCE_UNKNOWN';
        $link=$link||(((int)($stat['mode']??0)&0170000)===0120000)
            ||self::canonicalPathKey($path)===''||self::canonicalPathKey($real)!==self::canonicalPathKey($path);
        if($link)return 'HISTORICAL_EVIDENCE_LINK_REJECTED';
        try{if(!is_file($path))return 'HISTORICAL_EVIDENCE_NOT_REGULAR';}catch(Throwable $e){return 'HISTORICAL_EVIDENCE_UNKNOWN';}
        try{
            $regular=!$link&&is_file($path);
            $readable=$regular?is_readable($path):null;
        }catch(Throwable $e){return 'HISTORICAL_EVIDENCE_UNKNOWN';}
        $observation=['directory_listed'=>true,'present'=>true,'link'=>$link,'regular'=>$regular,'readable'=>$readable];
        $code=self::classifyArtifactObservation($observation);if($code!==null)return $code;
        try{$bytes=@file_get_contents($path);}catch(Throwable $e){$bytes=false;}
        if(!is_string($bytes))return 'HISTORICAL_EVIDENCE_ACCESS_DENIED';
        return hash_equals($hashes[$id],hash('sha256',$bytes))?null:'HISTORICAL_EVIDENCE_HASH_MISMATCH';
    }

    public static function report(string $stage,string $category,string $code,?string $artifactId=null):array
    {
        $rule=self::CODES[$code]??null;
        $artifactCodes=['HISTORICAL_EVIDENCE_MISSING','HISTORICAL_EVIDENCE_NOT_REGULAR','HISTORICAL_EVIDENCE_LINK_REJECTED',
            'HISTORICAL_EVIDENCE_ACCESS_DENIED','HISTORICAL_EVIDENCE_HASH_MISMATCH','HISTORICAL_EVIDENCE_UNKNOWN','HISTORICAL_MANIFEST_INVALID'];
        $artifactValid=in_array($code,$artifactCodes,true)
            ? in_array($artifactId,self::ARTIFACTS,true)
            : $artifactId===null;
        if($rule===null||$rule[0]!==$category||!in_array($stage,$rule[1],true)||!$artifactValid){
            $stage='unknown';$category='diagnostic';$code='PREFLIGHT_DIAGNOSTIC_INVALID';
            $message='The preflight failed without a valid sanitized diagnostic.';$artifactId=null;
        }else $message=$rule[2];
        return ['preflight'=>'BLOCKED','stage'=>$stage,'category'=>$category,'code'=>$code,
            'diagnostic_message'=>$message,'exit_code'=>1,'evidence_log'=>null,'artifact_id'=>$artifactId,
            'mutation_occurred'=>false,'lease_created'=>false];
    }
}
