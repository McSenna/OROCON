<?php
declare(strict_types=1);
require_once __DIR__ . '/AppointmentWorkflowException.php';
require_once __DIR__ . '/VerificationService.php';

final class AppointmentOfficialService
{
    private const MAX_NAME=200;
    private const MAX_POSITION=100;

    /** Source of truth for the initial migration and database-free contract tests. IDs are database-generated. */
    public static function initialOfficials(): array
    {
        return [
            ['Hon. Mariano Oriel A. Maddela','Punong Barangay'],
            ['Hon. Jose Howard S. Guan','SK Chairman'],
            ['Hon. Josephine A. Bandola','Barangay Kagawad'],
            ['Hon. Joanne Marie Lee-Buban','Barangay Kagawad'],
            ['Hon. Eliza F. Cas','Barangay Kagawad'],
            ['Hon. Jalaloden D. Cawasatig','Barangay Kagawad'],
            ['Hon. Manuel L. Deladia','Barangay Kagawad'],
            ['Hon. Jose L. Lumbes','Barangay Kagawad'],
            ['Hon. Analiza B. Sultan','Barangay Kagawad'],
        ];
    }

    public static function validateText(string $field,mixed $value): string
    {
        $limits=['full_name'=>self::MAX_NAME,'position'=>self::MAX_POSITION];
        if (!isset($limits[$field]) || !is_string($value)) throw new AppointmentWorkflowException('Enter a valid official ' . ($field==='position'?'position':'name') . '.',422);
        $value=trim($value);
        if ($value==='' || mb_strlen($value)>$limits[$field] || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',$value)) {
            throw new AppointmentWorkflowException('Official ' . ($field==='position'?'position':'name') . ' is required and must contain at most ' . $limits[$field] . ' characters.',422);
        }
        return $value;
    }

    public static function validateFlags(mixed $active,mixed $eligible): array
    {
        $valid=static fn($v): bool => is_bool($v) || (is_int($v) && ($v===0 || $v===1));
        if (!$valid($active) || !$valid($eligible)) throw new AppointmentWorkflowException('Official active and appointment_eligible values must be booleans.',422);
        return [(int)(bool)$active,(int)(bool)$eligible];
    }

    public static function validateId(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) throw new AppointmentWorkflowException('A valid official id is required.',422);
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($id===false) throw new AppointmentWorkflowException('A valid official id is required.',422);
        return (int)$id;
    }

    public static function revision(array $row): string
    {
        return hash('sha256',json_encode([
            (int)$row['id'],(string)$row['full_name'],(string)$row['position'],
            (int)$row['is_active'],(int)$row['appointment_eligible'],(string)($row['updated_at']??''),
        ],JSON_THROW_ON_ERROR));
    }

    public static function withRevision(array $row): array
    {
        $row['revision']=self::revision($row);
        return $row;
    }

    private static function transaction(PDO $pdo,callable $work): mixed
    {
        if ($pdo->inTransaction()) throw new RuntimeException('Official directory changes require their own transaction boundary.');
        if (!$pdo->beginTransaction()) throw new RuntimeException('Official directory transaction begin was not acknowledged.');
        try {
            $result=$work();
            if (!$pdo->commit()) throw new RuntimeException('Official directory transaction commit was not acknowledged.');
            return $result;
        } catch (Throwable $e) {
            if (!$pdo->inTransaction()) throw new RuntimeException('Official directory transaction ended before rollback could be confirmed.',0,$e);
            if (!$pdo->rollBack()) throw new RuntimeException('Official directory transaction rollback was not acknowledged.',0,$e);
            throw $e;
        }
    }

    private static function lockAdmin(PDO $pdo,int $actor): void
    {
        $s=$pdo->prepare('SELECT role,verification_status FROM users WHERE id=:id FOR UPDATE');
        $s->execute(['id'=>$actor]); $row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['role']!=='admin' || $row['verification_status']==='suspended') throw new AppointmentWorkflowException('Administrator authorization is no longer active.',403);
    }

    public static function eligible(PDO $pdo): array
    {
        $s=$pdo->query('SELECT id,full_name,position FROM barangay_officials WHERE is_active=1 AND appointment_eligible=1 ORDER BY full_name,id');
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminList(PDO $pdo): array
    {
        $s=$pdo->query('SELECT id,full_name,position,is_active,appointment_eligible,updated_at FROM barangay_officials ORDER BY full_name,id');
        return array_map([self::class,'withRevision'],$s->fetchAll(PDO::FETCH_ASSOC));
    }

    public static function create(PDO $pdo,int $actor,array $input): array
    {
        $name=self::validateText('full_name',$input['full_name']??null);
        $position=self::validateText('position',$input['position']??null);
        [$active,$eligible]=self::validateFlags($input['is_active']??null,$input['appointment_eligible']??null);
        return self::transaction($pdo,static function() use($pdo,$actor,$name,$position,$active,$eligible): array {
            self::lockAdmin($pdo,$actor);
            $check=$pdo->prepare('SELECT id FROM barangay_officials WHERE full_name=:name FOR UPDATE'); $check->execute(['name'=>$name]);
            if ($check->fetchColumn()!==false) throw new AppointmentWorkflowException('An official with this exact name already exists.',409);
            $s=$pdo->prepare('INSERT INTO barangay_officials(full_name,position,is_active,appointment_eligible) VALUES (:name,:position,:active,:eligible)');
            $s->execute(['name'=>$name,'position'=>$position,'active'=>$active,'eligible'=>$eligible]);
            $id=(int)$pdo->lastInsertId();
            VerificationService::auditLogStrict($pdo,'appointment_official_created',$actor,null,['official_id'=>$id,'is_active'=>$active,'appointment_eligible'=>$eligible]);
            $read=$pdo->prepare('SELECT id,full_name,position,is_active,appointment_eligible,updated_at FROM barangay_officials WHERE id=:id'); $read->execute(['id'=>$id]);
            $row=$read->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new RuntimeException('Created appointment official could not be reloaded.');
            return self::withRevision($row);
        });
    }

    public static function update(PDO $pdo,int $actor,array $input): array
    {
        $id=self::validateId($input['id']??null);
        $name=self::validateText('full_name',$input['full_name']??null);
        $position=self::validateText('position',$input['position']??null);
        [$active,$eligible]=self::validateFlags($input['is_active']??null,$input['appointment_eligible']??null);
        $revision=$input['expected_revision']??null;
        if (!is_string($revision) || preg_match('/^[a-f0-9]{64}$/D',$revision)!==1) throw new AppointmentWorkflowException('Reload this official and include its reviewed revision.',422);
        return self::transaction($pdo,static function() use($pdo,$actor,$id,$name,$position,$active,$eligible,$revision): array {
            self::lockAdmin($pdo,$actor);
            $s=$pdo->prepare('SELECT id,full_name,position,is_active,appointment_eligible,updated_at FROM barangay_officials WHERE id=:id FOR UPDATE'); $s->execute(['id'=>$id]); $before=$s->fetch(PDO::FETCH_ASSOC);
            if (!$before) throw new AppointmentWorkflowException('Official not found.',404);
            if (!hash_equals(self::revision($before),$revision)) throw new AppointmentWorkflowException('Official changed since you reviewed it. Reload before saving.',409);
            $check=$pdo->prepare('SELECT id FROM barangay_officials WHERE full_name=:name AND id<>:id FOR UPDATE'); $check->execute(['name'=>$name,'id'=>$id]);
            if ($check->fetchColumn()!==false) throw new AppointmentWorkflowException('An official with this exact name already exists.',409);
            if ((string)$before['full_name']===$name && (string)$before['position']===$position && (int)$before['is_active']===$active && (int)$before['appointment_eligible']===$eligible) return self::withRevision($before);
            $s=$pdo->prepare('UPDATE barangay_officials SET full_name=:name,position=:position,is_active=:active,appointment_eligible=:eligible WHERE id=:id');
            $s->execute(['name'=>$name,'position'=>$position,'active'=>$active,'eligible'=>$eligible,'id'=>$id]);
            if ($s->rowCount()!==1) throw new AppointmentWorkflowException('Official changed while the update was being processed.',409);
            VerificationService::auditLogStrict($pdo,'appointment_official_updated',$actor,null,['official_id'=>$id,'before'=>['full_name'=>$before['full_name'],'position'=>$before['position'],'is_active'=>(int)$before['is_active'],'appointment_eligible'=>(int)$before['appointment_eligible']],'after'=>['full_name'=>$name,'position'=>$position,'is_active'=>$active,'appointment_eligible'=>$eligible]]);
            $s=$pdo->prepare('SELECT id,full_name,position,is_active,appointment_eligible,updated_at FROM barangay_officials WHERE id=:id'); $s->execute(['id'=>$id]); $row=$s->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new RuntimeException('Updated appointment official could not be reloaded.');
            return self::withRevision($row);
        });
    }
}
