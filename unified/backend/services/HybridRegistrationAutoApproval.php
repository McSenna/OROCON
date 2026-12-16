<?php
declare(strict_types=1);
require_once __DIR__.'/ResidentMatchingService.php';

/** Production hybrid (automatic + manual) registration decision.
 * Pure policy validation plus locked read-only database checks; it never writes.
 * Automatic approval requires a separately approved, pinned artifact. Every
 * uncertain, missing, corrected or conflicting signal routes to manual review.
 * No biometric, liveness or facial-comparison input is accepted or consulted.
 */
final class HybridRegistrationAutoApproval
{
    public const SCHEMA='oroconnect.hybrid-registration-auto-approval.v1';
    public const CORROBORATION=['birthdate','address'];
    public const MANDATORY_DUPLICATE_CHECKS=['email','masterlist_link','pending_claim'];
    public const OPTIONAL_DUPLICATE_CHECKS=['phone_number'];
    /** Identity fields a resident may correct, but whose correction forbids automatic approval. */
    public const IDENTITY_FIELDS=['first_name','middle_name','last_name','suffix','birthdate','id_number'];
    public const ID_TYPES=['national_id','postal_id','drivers_license'];

    private static function require(bool $ok,string $code):void{if(!$ok)throw new RuntimeException($code);}
    private static function reference(mixed $v):bool{return is_string($v)&&trim($v)!==''&&strlen($v)<=160&&preg_match('//u',$v)===1&&!preg_match('/[\x00-\x1F\x7F]/',$v);}

    /** Deterministic schema validation; it does not prove the approver's authority. */
    public static function validateArtifact(mixed $a,int $now,bool $synthetic=false): array
    {
        self::require(is_array($a)&&!array_is_list($a),'HYBRID_APPROVAL_ARTIFACT_REQUIRED');
        $keys=['schema','approved','synthetic_only','version','approved_by','approval_reference','policy_sha256','expires_at','name_matching','fuzzy_matching',
            'required_corroboration','require_verified_email','allowed_email_domains','accepted_id_types','duplicate_checks','corrected_identity_fields','biometric_verification','liveness_detection'];
        self::require(array_diff(array_keys($a),$keys)===[]&&array_diff($keys,array_keys($a))===[],'HYBRID_APPROVAL_ARTIFACT_FIELDS_REQUIRED');
        self::require($a['schema']===self::SCHEMA&&$a['approved']===true&&$a['synthetic_only']===$synthetic,'HYBRID_APPROVAL_NOT_APPROVED');
        foreach(['version','approved_by','approval_reference']as $k)self::require(self::reference($a[$k]),'HYBRID_APPROVAL_RECORD_REQUIRED');
        self::require(is_string($a['policy_sha256'])&&preg_match('/^[a-f0-9]{64}$/D',$a['policy_sha256'])===1,'HYBRID_APPROVAL_DIGEST_REQUIRED');
        self::require(is_int($a['expires_at'])&&$a['expires_at']>$now,'HYBRID_APPROVAL_EXPIRED');
        self::require($a['name_matching']==='strict-normalized-four-field'&&$a['fuzzy_matching']===false,'HYBRID_STRICT_NAME_MATCHING_REQUIRED');
        $c=$a['required_corroboration'];
        self::require(is_array($c)&&array_is_list($c)&&$c!==[]&&count(array_unique($c))===count($c)&&array_diff($c,self::CORROBORATION)===[]&&in_array('birthdate',$c,true),'HYBRID_CORROBORATION_REQUIRED');
        self::require($a['require_verified_email']===true,'HYBRID_VERIFIED_EMAIL_REQUIRED');
        $d=$a['allowed_email_domains'];self::require(is_array($d)&&array_is_list($d)&&$d!==[]&&count($d)<=10,'HYBRID_EMAIL_DOMAINS_REQUIRED');
        foreach($d as $domain)self::require(is_string($domain)&&preg_match('/^(?=.{3,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/D',$domain)===1,'HYBRID_EMAIL_DOMAIN_INVALID');
        $t=$a['accepted_id_types'];self::require(is_array($t)&&array_is_list($t)&&$t!==[]&&count(array_unique($t))===count($t)&&array_diff($t,self::ID_TYPES)===[],'HYBRID_ID_TYPES_REQUIRED');
        $dup=$a['duplicate_checks'];
        self::require(is_array($dup)&&array_is_list($dup)&&count(array_unique($dup))===count($dup)&&array_diff(self::MANDATORY_DUPLICATE_CHECKS,$dup)===[]
            &&array_diff($dup,[...self::MANDATORY_DUPLICATE_CHECKS,...self::OPTIONAL_DUPLICATE_CHECKS])===[],'HYBRID_DUPLICATE_CHECKS_REQUIRED');
        self::require($a['corrected_identity_fields']==='manual-review','HYBRID_CORRECTION_REVIEW_REQUIRED');
        self::require($a['biometric_verification']===false&&$a['liveness_detection']===false,'HYBRID_BIOMETRICS_FORBIDDEN');
        return $a;
    }

    /**
     * @param array $match   ResidentMatchingService::classifyForRegistration result (same transaction)
     * @param array $details server-validated submitted details (resident spelling preserved)
     * @param array $evidence server-owned facts: user_id, verification_log_id, government_id_type,
     *                       government_id_path, email_ownership_verified, observations, corrections, review_reason_codes
     * @return array{eligible:bool,reasons:list<string>,resident_id:?int,policy_reference:string,policy_version:string}
     */
    public static function evaluate(PDO $db,array $artifact,array $match,array $details,array $evidence,?int $now=null,bool $synthetic=false): array
    {
        $now??=time();$reasons=[];$residentId=null;
        try{$artifact=self::validateArtifact($artifact,$now,$synthetic);}catch(RuntimeException){
            return ['eligible'=>false,'reasons'=>['automatic_policy_invalid'],'resident_id'=>null,'policy_reference'=>'','policy_version'=>''];
        }
        if(!$db->inTransaction())throw new LogicException('Hybrid approval requires the registration transaction.');

        // 1. Exactly one eligible Masterlist candidate (the classifier already
        //    returns ambiguous/linked/conflicting/no-match for everything else).
        $candidates=$match['candidates']??null;
        if(($match['classification']??null)!==ResidentMatchingService::POSSIBLE_MATCH||(int)($match['candidate_count']??0)!==1
            ||(int)($match['strong_candidate_count']??0)!==1||!is_array($candidates)||count($candidates)!==1||!is_array($candidates[0]))
            $reasons[]=match($match['classification']??null){
                ResidentMatchingService::NO_MATCH=>'masterlist_no_match',
                ResidentMatchingService::AMBIGUOUS_MATCH=>'masterlist_multiple_matches',
                ResidentMatchingService::ALREADY_LINKED=>'masterlist_record_already_linked',
                ResidentMatchingService::CONFLICTING_IDENTITY=>'masterlist_conflicting_identity',
                default=>'masterlist_match_not_unique'};
        $row=null;
        if($reasons===[]){
            $residentId=(int)($candidates[0]['id']??0);
            $q=$db->prepare('SELECT id,user_id,first_name,middle_name,last_name,suffix,birthdate,house_no,address,purok,record_source,masterlist_status FROM residents WHERE id=?');
            // Rows are already locked FOR UPDATE by classifyForRegistration in this transaction.
            $q->execute([$residentId]);$row=$q->fetch(PDO::FETCH_ASSOC)?:null;
            if($row===null||!ResidentMatchingService::isEligibleOfficialRecord($row))$reasons[]='masterlist_record_not_active';
            elseif($row['user_id']!==null)$reasons[]='masterlist_record_already_linked';
        }

        // 2. Strict four-field name equality (case/space/Unicode-form only).
        if($row!==null){
            $submitted=ResidentMatchingService::strictIdentityNames($details);$official=ResidentMatchingService::strictIdentityNames($row);
            if($submitted===null||$official===null)$reasons[]='name_normalization_uncertain';
            elseif($submitted!==$official)$reasons[]='name_spelling_differs';

            // 3. Required corroboration must be present on BOTH sides and agree;
            //    any present-but-different identity detail is a conflict.
            $values=[
                'birthdate'=>[ResidentMatchingService::normalizeDate($details['birthdate']??null),ResidentMatchingService::normalizeDate($row['birthdate']??null)],
                'address'=>[ResidentMatchingService::normalizeAddress($details['address']??null,$details['house_no']??null,$details['purok']??null),
                    ResidentMatchingService::normalizeAddress($row['address']??null,$row['house_no']??null,$row['purok']??null)],
            ];
            foreach($values as $field=>[$mine,$theirs]){
                if(in_array($field,$artifact['required_corroboration'],true)&&($mine===''||$theirs===''))$reasons[]='missing_required_'.$field;
                if($mine!==''&&$theirs!==''&&!hash_equals($theirs,$mine))$reasons[]=$field.'_conflict';
            }
        }

        // 4. The matched identity fields must be the ones read from the ID.
        //    Residents may correct OCR; corrected identity goes to a human.
        $observations=$evidence['observations']??null;$corrections=$evidence['corrections']??null;$codes=$evidence['review_reason_codes']??null;
        if(!is_array($observations)||!is_array($corrections)||!is_array($codes))$reasons[]='ocr_evidence_unavailable';
        else{
            foreach(self::IDENTITY_FIELDS as $field)if(array_key_exists($field,$corrections)){$reasons[]='identity_field_corrected';break;}
            foreach(['first_name','last_name','birthdate','middle_name','suffix']as $field){
                $value=$details[$field]??null;$optional=in_array($field,['middle_name','suffix'],true);
                if($optional&&($value===null||trim((string)$value)===''))continue;
                $o=$observations[$field]??null;
                if(!is_array($o)||($o['quality']??null)!=='observed'||!is_string($o['value']??null)){$reasons[]='identity_field_not_read_from_id';break;}
                $same=$field==='birthdate'
                    ?ResidentMatchingService::normalizeDate($o['value'])===ResidentMatchingService::normalizeDate($value)
                    :ResidentMatchingService::strictIdentityNames(['first_name'=>'x','last_name'=>'x',$field=>$o['value']])===ResidentMatchingService::strictIdentityNames(['first_name'=>'x','last_name'=>'x',$field=>$value]);
                if(!$same){$reasons[]='identity_field_differs_from_id';break;}
            }
            if(array_intersect($codes,['unreadable_id','manual_identity_entry'])!==[])$reasons[]='id_not_fully_readable';
        }

        // 5. Verified Gmail (or other approved domain) ownership.
        $email=is_string($details['email']??null)?$details['email']:'';
        if(($evidence['email_ownership_verified']??false)!==true)$reasons[]='email_ownership_unverified';
        if(filter_var($email,FILTER_VALIDATE_EMAIL)===false||!in_array(strtolower(substr(strrchr($email,'@')?:'',1)),$artifact['allowed_email_domains'],true))$reasons[]='email_domain_not_approved';

        // 6. Accepted ID evidence bound to this new account.
        if(!in_array($evidence['government_id_type']??null,$artifact['accepted_id_types'],true))$reasons[]='id_type_not_approved';
        if(!is_string($evidence['government_id_path']??null)||trim($evidence['government_id_path'])==='')$reasons[]='id_evidence_missing';
        $user=(int)($evidence['user_id']??0);$log=(int)($evidence['verification_log_id']??0);
        if($user<1||$log<1)$reasons[]='submission_binding_missing';

        // 7. Duplicate-account checks (locked reads in the same transaction).
        if($user>0){
            $q=$db->prepare('SELECT COUNT(*) FROM users WHERE LOWER(email)=LOWER(?) AND id<>?');$q->execute([$email,$user]);
            if((int)$q->fetchColumn()!==0)$reasons[]='duplicate_email_account';
            $q=$db->prepare('SELECT COUNT(*) FROM residents WHERE user_id=?');$q->execute([$user]);
            if((int)$q->fetchColumn()!==0)$reasons[]='account_already_has_resident';
            if(in_array('phone_number',$artifact['duplicate_checks'],true)){
                $phone=preg_replace('/\D+/','',(string)($details['phone_number']??''))??'';
                $q=$db->prepare("SELECT phone_number FROM users WHERE id<>? AND phone_number IS NOT NULL AND phone_number<>''");$q->execute([$user]);
                foreach($q->fetchAll(PDO::FETCH_COLUMN) as $other)if($phone!==''&&preg_replace('/\D+/','',(string)$other)===$phone){$reasons[]='duplicate_phone_account';break;}
            }
            if($residentId!==null&&$residentId>0){
                $q=$db->prepare("SELECT COUNT(*) FROM face_verification_logs WHERE matched_resident_id=? AND id<>? AND verification_status IN ('pending','under_review','verified','manually_approved','auto_approved')");
                $q->execute([$residentId,$log]);if((int)$q->fetchColumn()!==0)$reasons[]='competing_claim_for_masterlist_record';
            }
        }

        $reasons=array_values(array_unique($reasons));
        return ['eligible'=>$reasons===[],'reasons'=>$reasons,'resident_id'=>$reasons===[]?$residentId:null,
            'policy_reference'=>$artifact['approval_reference'],'policy_version'=>$artifact['version']];
    }
}
