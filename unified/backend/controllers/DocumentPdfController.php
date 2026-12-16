<?php
declare(strict_types=1);
require_once __DIR__.'/../config/database.php';
require_once __DIR__.'/../helpers/admin.php';
require_once __DIR__.'/../helpers/csrf.php';
require_once __DIR__.'/../services/DocumentPdfWorkflow.php';
require_once __DIR__.'/../services/RegistrationIntakeJson.php';
final class DocumentPdfController
{
 private static function service(PDO $db):DocumentPdfWorkflow{return DocumentPdfWorkflow::forRuntime($db)??throw new DocumentWorkflowException('Retained PDF review is not configured. Existing requests are preserved.',503);}
 private static function requestId(mixed $v):int{if(!is_int($v)||$v<1)throw new DocumentWorkflowException('A valid request ID is required.',422);return $v;}
 private static function text(array $v,string $k):string{if(!is_string($v[$k]??null))throw new DocumentWorkflowException('The documented PDF fields are required.',422);return $v[$k];}
 private static function body(string $op):array{
  oroconnect_csrf_require();$raw=file_get_contents('php://input',false,null,0,16385);if(!is_string($raw)||strlen($raw)>16384)throw new DocumentWorkflowException('PDF request exceeds its limit.',413);
  $v=RegistrationIntakeJson::decode($raw,$op,$_SERVER['CONTENT_TYPE']??'');if(!$v['valid'])throw new DocumentWorkflowException('Invalid PDF request.',$v['http_status'],$v['errors']);return (array)$v['data'];
 }
 private static function perform(Closure $work):void{
  $actor=oroconnect_require_admin();try{$result=$work((int)$actor['id'],getDatabase());}catch(DocumentWorkflowException $e){jsonResponse(false,$e->getMessage(),$e->data,$e->httpStatus);}catch(Throwable){jsonResponse(false,'PDF operation unconfirmed. Reload its retained state before any further action.',[],503);}jsonResponse(true,'Retained PDF workflow.',$result);
 }
 private static function query(bool $file=false):array{
  $keys=array_keys($_GET);sort($keys);$expected=$file?['artifact_id','request_id']:['request_id'];if($keys!==$expected)throw new DocumentWorkflowException('Invalid PDF query.',422);
  $id=filter_var($_GET['request_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)throw new DocumentWorkflowException('Invalid request ID.',422);return [$id,$_GET['artifact_id']??null];
 }
 public static function review():void{self::perform(function(int $actor,PDO $db):array{[$id]=self::query();return self::service($db)->view($actor,$id);});}
 public static function generate():void{self::perform(function(int $actor,PDO $db):array{$v=self::body('document_pdf_generate');$expected=$v['expected_artifact_id']??null;$refresh=$v['refresh_authoritative']??false;$reason=$v['correction_reason']??'';if(($expected!==null&&!is_string($expected))||!is_bool($refresh)||!is_string($reason))throw new DocumentWorkflowException('Invalid PDF generation fields.',422);return self::service($db)->generate($actor,self::requestId($v['request_id']??null),self::text($v,'operation_id'),$expected,$refresh,$reason);});}
 public static function decision():void{self::perform(function(int $actor,PDO $db):array{$v=self::body('document_pdf_decision');return self::service($db)->decide($actor,self::requestId($v['request_id']??null),self::text($v,'artifact_id'),self::text($v,'pdf_sha256'),self::text($v,'decision'),self::text($v,'reason'),self::text($v,'operation_id'));});}
 private static function pdf(array $v,int $id):never{header('Content-Type: application/pdf');header('Cache-Control: private, no-store, max-age=0');header('X-Content-Type-Options: nosniff');header('Content-Disposition: inline; filename="document-'.$id.'-'.$v['state'].'.pdf"');header('X-OroConnect-PDF-SHA256: '.$v['sha256']);header('X-OroConnect-PDF-State: '.$v['state']);echo $v['content'];exit;}
 public static function file():void{self::perform(function(int $actor,PDO $db):array{[$id,$artifact]=self::query(true);if(!is_string($artifact))throw new DocumentWorkflowException('Invalid artifact.',422);self::pdf(self::service($db)->file($actor,$id,$artifact),$id);});}
 public static function output():void{self::perform(function(int $actor,PDO $db):array{$v=self::body('document_pdf_output');$id=self::requestId($v['request_id']??null);self::pdf(self::service($db)->output($actor,$id,self::text($v,'artifact_id'),self::text($v,'pdf_sha256'),self::text($v,'kind'),self::text($v,'operation_id')),$id);});}
}
