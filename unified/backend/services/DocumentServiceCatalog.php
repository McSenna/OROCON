<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentFinanceService.php';require_once __DIR__.'/DocumentServicePolicy.php';
final class DocumentServiceCatalog
{
    public static function read(PDO $db,?DocumentServicePolicy $policy=null,?int $owner=null):array
    {
        $rows=$db->query('SELECT id,name,description,is_active FROM document_types WHERE is_active=1 ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);$out=[];
        $finance=new DocumentFinanceService($db);
        foreach($rows as $row){$type=DocumentRequestCatalog::canonicalType((string)$row['name']);if($type===null)continue;
            $row['name']=$type;$row['purpose_options']=DocumentRequestCatalog::services()[$type]['purposes'];
            $row['purposes_provisional']=DocumentRequestCatalog::isProvisional();$row['fee']=$finance->fee($type);
            $row['policy']=$policy?->publicView($type)??['state'=>'unconfigured','configured'=>false,'supporting_requirements'=>[]];
            $row['payment_method']='Pay upon pickup';$row['payment_location']='Barangay Hall';
            if($owner!==null){require_once __DIR__.'/DocumentResidentProfile.php';
                $row['applicant']=DocumentResidentProfile::owned($db,$owner,$type,$row['policy']['required_resident_fields']??[]);}
            $row['total_amount_due_centavos']=$row['fee']['amount_centavos']??null;$out[]=$row;
        }return $out;
    }
}
