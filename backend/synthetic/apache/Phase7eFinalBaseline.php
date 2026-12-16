<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
/** Final B-only preflight policy. No I/O, connection or cleanup on import. */
final class Phase7eFinalBaseline
{
    public static function assertRecovery(array $r):void
    {
        $exact=['verification'=>'PASS','queries'=>'SELECT_only','database'=>'127.0.0.1:3307/oroconnect_func_test',
            'owned_two_rows_absent'=>true,'all_original_rows_unchanged'=>true,'exact_retained_history_preserved'=>true,
            'original_file_count'=>376,'all_original_file_hashes_unchanged'=>true,'lease_archived_verified'=>true,'active_lease_absent'=>true,
            'row_manifest_sha256'=>'d5411caddaff3fb6ca94d3b479195fc1e5e535bb0328214dbd1ff58a8afbbbb0',
            'upload_manifest_sha256'=>'61299216d14f68d077ad4710c574d5461e416eadf421841ff1d85ae129c36d27',
            'recovery_receipt_sha256'=>'c701860ca30128dfff4f99d969a0e4005edd5712601e77f665899b5a5c8e77c7',
            'recovery_result_sha256'=>'387d1ceb90bd129a684f18c17e86602719fab3bf1770383ca929b060ed6f2497'];
        foreach($exact as $key=>$value)if(!array_key_exists($key,$r)||$r[$key]!==$value)throw new RuntimeException('Reviewed recovered baseline required');
    }
}
