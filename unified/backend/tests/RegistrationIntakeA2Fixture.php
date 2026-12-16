<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeA2Migration.php';
require_once __DIR__.'/../services/RegistrationIntakeRepository.php';

final class RegistrationIntakeA2Fixture
{
    public static function codec(): RegistrationIntakePersistenceData
    {
        return new RegistrationIntakePersistenceData([
            'field_version'=>'synthetic-field-v1','profile_version'=>'synthetic-profile-v1','parser_version'=>'synthetic-parser-v1',
            'upload_notice'=>['version'=>'synthetic-upload-not-approved','sha256'=>str_repeat('a',64)],
            'submission_notice'=>['version'=>'synthetic-submit-not-approved','sha256'=>str_repeat('b',64)],
            'profiles'=>['synthetic-national-front'=>['id_type'=>'national_id','sides'=>['front']],
                'synthetic-postal-two'=>['id_type'=>'postal_id','sides'=>['front','back']]],
        ]);
    }
    public static function notice(bool $submit=false): stdClass
    { return (object)['notice_version'=>$submit?'synthetic-submit-not-approved':'synthetic-upload-not-approved','notice_sha256'=>str_repeat($submit?'b':'a',64),'accepted'=>true]; }
    public static function draft(?string $request=null): stdClass
    { return (object)['schema_version'=>'registration-intake.v1','request_id'=>$request??bin2hex(random_bytes(16)),
        'id_type'=>'national_id','profile_id'=>'synthetic-national-front','upload_consent'=>self::notice()]; }
    public static function details(): stdClass
    { return (object)['first_name'=>'A','last_name'=>'李','email'=>'synthetic@fixture.invalid','phone_number'=>'09000000000']; }
    public static function evidence(): array
    { return ['side'=>'front','storage_reference'=>'uploads/id_verify/'.str_repeat('a',64).'.jpg','mime'=>'image/jpeg',
        'byte_count'=>1024,'content_sha256'=>str_repeat('c',64),'declared_capture_source'=>'gallery']; }
    public static function extraction(string $evidenceId): array
    { return ['outcome'=>'review_required','recognized_type'=>'national_id','fields'=>[
        'first_name'=>['value'=>'A','quality'=>'observed','source'=>['evidence_id'=>$evidenceId,'side'=>'front','label'=>'Given names','line'=>1]],
        'birthdate'=>['value'=>null,'quality'=>'missing','source'=>['evidence_id'=>$evidenceId,'side'=>'front','label'=>null,'line'=>null]],
        ],'issues'=>['missing_birthdate'],'completeness_label'=>'low','processing_ms'=>10]; }
    public static function legacySchema(PDO $pdo): void
    {
        RegistrationIntakeA2Scope::verify($pdo);
        if ((int)$pdo->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn()!==0)
            throw new RuntimeException('A2_FRESH_FIXTURE_REQUIRED');
        $sql=(string)file_get_contents(__DIR__.'/../schema.sql');
        preg_match_all('/CREATE TABLE IF NOT EXISTS `\w+` \([\s\S]*?\) ENGINE=InnoDB[^;]*;/',$sql,$tables);
        if(count($tables[0])<20) throw new RuntimeException('A2_SCHEMA_EXTRACTION_FAILED');
        // CREATE definitions ONLY. Never execute USE, database creation or source seeds.
        foreach($tables[0] as $ddl)$pdo->exec($ddl);
    }
    public static function legacySnapshot(PDO $pdo): array
    {
        $snapshot=[];
        foreach($pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_COLUMN) as $table) {
            if(str_starts_with($table,'registration_intake'))continue;
            if(!preg_match('/^[a-z_]+$/D',$table))throw new RuntimeException('A2_TABLE_NAME_INVALID');
            $ddl=$pdo->query('SHOW CREATE TABLE `'.$table.'`')->fetch(PDO::FETCH_NUM)[1];
            // InnoDB sequence allocation is not rolled back. Compare definitions
            // and every row/PK; an expected sequence gap is not record mutation.
            $ddl=preg_replace('/ AUTO_INCREMENT=\d+/','',$ddl);
            $rows=$pdo->query('SELECT * FROM `'.$table.'` ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
            $snapshot[$table]=hash('sha256',serialize([$ddl,$rows]));
        }
        return $snapshot;
    }
}
