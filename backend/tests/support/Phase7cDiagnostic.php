<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}

/** No exception text, file path or caller-provided diagnostic data is emitted. */
final class Phase7cDiagnostic
{
    private const STAGES=['internal','bootstrap','runtime_identity','database_identity','original_baseline','original_rows','fixture_manifest',
        'anchor_loading','anchor_composition','reconciled_rows','upload_root','upload_scan','reconciled_files','fixture_absence',
        'retained_history','owned_inventory','observer_arguments','observer_anchor','observer_rows','observer_files','complete'];
    private static string $stage='internal';
    public static function at(string $stage): void { self::$stage=in_array($stage,self::STAGES,true)?$stage:'internal'; }
    public static function failure(): array { return ['verification'=>'FAIL','stage'=>self::$stage,'code'=>'VERIFICATION_FAILED']; }
}
