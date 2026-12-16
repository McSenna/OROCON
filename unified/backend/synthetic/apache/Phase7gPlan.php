<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/Phase7fPlan.php';
/** Explicit post-F-R anchor only. No connection, file read or I/O on import. */
final class Phase7gPlan
{
    public const BEFORE='d752b73a77d1322539dc03fc090bda3f4ec2fb5164e57b8c60b5ac37d2b3f8b3';
    public const STOPPED='33e6ae018c9ab5163ac1d63c03f1957fa9fc36e39e09e17005fa17669f1a5027';
    public const FILES='61299216d14f68d077ad4710c574d5461e416eadf421841ff1d85ae129c36d27';
    public static function assertIdentity(array $identity):void
    {
        if(($identity['db']??null)!=='oroconnect_func_test'||(int)($identity['port']??0)!==3307
            ||strtolower(str_replace('\\','/',(string)($identity['datadir']??'')))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/'
            ||!in_array($identity['isolation']??null,['REPEATABLE-READ','SERIALIZABLE'],true))Phase7dPlan::refuse();
    }
    public static function assertPreflightState(string $rowManifest,string $fileManifest,int $fileCount,array $activeLeases,int $availableSlots):void
    {
        if($rowManifest!==self::BEFORE||$fileManifest!==self::FILES||$fileCount!==376
            ||$activeLeases!==[]||$availableSlots<2)Phase7dPlan::refuse();
    }
    public static function assertArchivedObserver(array $post):void
    {
        if(($post['verification']??null)!=='PASS'||($post['queries']??null)!=='SELECT_only'
            ||($post['run']??null)!=='14ff245b3a483d1ff73b8e38f5ba76d4'||($post['phase']??null)!=='--after-archive'
            ||($post['after_row_manifest_sha256']??null)!==self::BEFORE
            ||($post['all_original_file_hashes_unchanged']??null)!==true||($post['original_file_count']??null)!==376
            ||($post['lease_archived']??null)!==true)Phase7dPlan::refuse();
    }
    public static function recoveryEvidence(string $result,string $receipt,string $lease):array
    {
        if(hash('sha256',$result)!=='48cc9cb97c856aa691cbe540af2c1ced65e59188644eabd2dd3e5cb4e55cdb07'
            ||hash('sha256',$receipt)!=='0d82095f9d9a99fa53b262c960fa0c83a05b238683fc6e26f67e4d9232140beb'
            ||$lease!=='14ff245b3a483d1ff73b8e38f5ba76d4')Phase7dPlan::refuse();
        $r=json_decode($result,true,512,JSON_THROW_ON_ERROR);
        if($r['cleanup']!=='PASS'||$r['deleted_row_count']!==15
            ||$r['before_row_manifest_sha256']!==self::STOPPED
            ||$r['after_row_manifest_sha256']!==self::BEFORE
            ||$r['upload_manifest_sha256']!==self::FILES||$r['original_file_count']!==376||$r['all_original_rows_unchanged']!==true
            ||$r['original_files_unchanged']!==true||$r['active_lease_absent']!==true||$r['owned_roots_absent']!==true
            ||$r['independent_preservation']['verification']!=='PASS'||$r['final_verification']['verification']!=='PASS')Phase7dPlan::refuse();
        return $r;
    }
}
