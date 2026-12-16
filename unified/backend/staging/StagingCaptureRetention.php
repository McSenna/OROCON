<?php
declare(strict_types=1);

/**
 * Pure synthetic capture contracts. Metadata and manifests are data, not trust.
 * No file reader/writer, timer, database, provider or authority is installed.
 */
final class StagingCaptureRetention
{
    private const RECORD_KEYS=['id','run_id','channel','recipient','captured_at','expires_at','sha256'];

    /** Same six-field fixture format as the unchanged memory-only OTP adapter. */
    public static function validateManifest(array $manifest): array
    {
        $keys=['run_id','recipients','not_before','expires_at','retention_seconds','max_messages'];
        if (!self::exactKeys($manifest,$keys)
            || !self::hex($manifest['run_id'],64)
            || !is_array($manifest['recipients']) || !array_is_list($manifest['recipients'])
            || count($manifest['recipients'])<1 || count($manifest['recipients'])>32
            || !is_int($manifest['not_before']) || $manifest['not_before']<0
            || !is_int($manifest['expires_at']) || $manifest['expires_at']<=$manifest['not_before']
            || $manifest['expires_at']-$manifest['not_before']>3600
            || !is_int($manifest['retention_seconds']) || $manifest['retention_seconds']<1 || $manifest['retention_seconds']>300
            || !is_int($manifest['max_messages']) || $manifest['max_messages']<1 || $manifest['max_messages']>64) {
            throw new InvalidArgumentException('Synthetic capture manifest refused.');
        }
        $seen=[];
        foreach ($manifest['recipients'] as $recipient) {
            if (!is_string($recipient) || strlen($recipient)>254 || $recipient!==strtolower($recipient)
                || filter_var($recipient,FILTER_VALIDATE_EMAIL)===false || !str_ends_with($recipient,'.invalid')
                || isset($seen[$recipient])) {
                throw new InvalidArgumentException('Synthetic capture manifest refused.');
            }
            $seen[$recipient]=true;
        }
        return $manifest;
    }

    public static function allowsEmail(string $email,array $manifest,int $now): bool
    {
        try {
            $manifest=self::validateManifest($manifest);
            return $now>=$manifest['not_before'] && $now<$manifest['expires_at']
                && in_array($email,$manifest['recipients'],true);
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** Caller flags/hostnames cannot establish runtime identity or private ACLs. */
    public static function requireRuntime(#[SensitiveParameter] array $claims=[]): never
    {
        throw new RuntimeException('Independent capture identity and protected runtime storage are unavailable.');
    }

    /**
     * Validate a complete observed metadata set and propose retention only.
     * This does not observe a filesystem or prove provenance, atomic quota
     * reservation, trusted clock, independent identity or physical deletion.
     */
    public static function reconcile(array $manifest,array $records,int $now,?int $previousTime=null,array $smsRecipients=[]): array
    {
        $manifest=self::validateManifest($manifest);
        if ($now<$manifest['not_before'] || ($previousTime!==null && ($previousTime<0 || $now<$previousTime))
            || !array_is_list($records) || count($records)>2*$manifest['max_messages']
            || !array_is_list($smsRecipients) || count($smsRecipients)>32) {
            throw new RuntimeException('Capture reconciliation refused.');
        }
        $seenSms=[];
        foreach ($smsRecipients as $recipient) {
            if (!is_string($recipient) || preg_match('/\A(?:STAGING-SMS-[A-Z0-9_-]{1,48}|09000000000)\z/D',$recipient)!==1
                || isset($seenSms[$recipient])) {
                throw new RuntimeException('Capture reconciliation refused.');
            }
            $seenSms[$recipient]=true;
        }
        $seen=[]; $counts=['email'=>0,'sms'=>0]; $retained=['email'=>0,'sms'=>0]; $retain=[]; $expired=[];
        foreach ($records as $record) {
            if (!is_array($record) || !self::exactKeys($record,self::RECORD_KEYS)
                || !self::hex($record['id'],32) || isset($seen['#'.$record['id']])
                || $record['run_id']!==$manifest['run_id']
                || !in_array($record['channel'],['email','sms'],true) || !is_string($record['recipient'])
                || !is_int($record['captured_at']) || $record['captured_at']<$manifest['not_before']
                || $record['captured_at']>=$manifest['expires_at'] || $record['captured_at']>$now
                || !is_int($record['expires_at']) || !self::hex($record['sha256'],64)) {
                throw new RuntimeException('Capture reconciliation refused.');
            }
            // Clip before addition to avoid overflow even near PHP_INT_MAX.
            $expiry=$record['captured_at']+min($manifest['retention_seconds'],$manifest['expires_at']-$record['captured_at']);
            if ($record['expires_at']!==$expiry
                || ($record['channel']==='email' && !in_array($record['recipient'],$manifest['recipients'],true))
                || ($record['channel']==='sms' && !in_array($record['recipient'],$smsRecipients,true))
                || ++$counts[$record['channel']]>$manifest['max_messages']) {
                throw new RuntimeException('Capture reconciliation refused.');
            }
            $seen['#'.$record['id']]=true;
            if ($record['expires_at']<=$now) { $expired[]=$record; }
            else { $retain[]=$record; ++$retained[$record['channel']]; }
        }
        return ['run_id'=>$manifest['run_id'],'retain'=>$retain,'expired'=>$expired,'can_capture'=>[
            'email'=>$now<$manifest['expires_at'] && $retained['email']<$manifest['max_messages'],
            'sms'=>$now<$manifest['expires_at'] && $retained['sms']<$manifest['max_messages'],
        ]];
    }

    /** Exact expected/observed agreement is necessary, never sufficient authority. */
    public static function cleanupPlan(array $manifest,array $expected,?array $observed,int $now,?int $previousTime=null,array $smsRecipients=[]): array
    {
        if ($observed===null) { throw new RuntimeException('Capture cleanup observation unavailable.'); }
        $plan=self::reconcile($manifest,$expected,$now,$previousTime,$smsRecipients);
        self::reconcile($manifest,$observed,$now,$previousTime,$smsRecipients);
        if (count($expected)!==count($observed)) { throw new RuntimeException('Capture cleanup ownership mismatch.'); }
        $index=[];
        foreach ($observed as $record) { $index['#'.$record['id']]=$record; }
        foreach ($expected as $record) {
            $match=$index['#'.$record['id']]??null;
            if ($match===null) { throw new RuntimeException('Capture cleanup ownership mismatch.'); }
            foreach (self::RECORD_KEYS as $key) {
                if ($record[$key]!==$match[$key]) { throw new RuntimeException('Capture cleanup ownership mismatch.'); }
            }
        }
        return $plan['expired'];
    }

    private static function exactKeys(array $value,array $keys): bool
    {
        return array_diff($keys,array_keys($value))===[] && array_diff(array_keys($value),$keys)===[];
    }

    private static function hex(mixed $value,int $length): bool
    {
        return is_string($value) && strlen($value)===$length && preg_match('/\A[a-f0-9]+\z/D',$value)===1;
    }
}
