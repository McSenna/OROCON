<?php
declare(strict_types=1);
require_once __DIR__.'/ScheduledEmailQueue.php';

/** Trusted adapters supply a fresh session administrator, CSRF proof and queue.
 * No HTTP field can supply an actor, runtime grant, transport or provider URL. */
final class ScheduledEmailHttp
{
    public function __construct(private Closure $administrator,private Closure $csrf,private Closure $queue) {}
    private static function reply(int $status,bool $success,string $message,array $data): array
    { return ['status'=>$status,'body'=>['success'=>$success,'message'=>$message,'data'=>$data]]; }
    private static function body(string $raw,array $server,array $allowed,array $required): array
    {
        $contentType=strtolower(trim(explode(';',(string)($server['CONTENT_TYPE']??''),2)[0]));
        if ($contentType!=='application/json' || strlen($raw)>131072) throw new InvalidArgumentException('Invalid JSON request.');
        $value=json_decode($raw,false,8,JSON_THROW_ON_ERROR);
        if (!$value instanceof stdClass) throw new InvalidArgumentException('Object required.');
        $fields=get_object_vars($value);
        if (array_diff(array_keys($fields),$allowed) || array_diff($required,array_keys($fields))) throw new InvalidArgumentException('Invalid request fields.');
        return $fields;
    }
    private static function integer(mixed $value,int $minimum,int $maximum): int
    {
        if (!is_string($value) || !preg_match('/^(0|[1-9][0-9]{0,9})$/D',$value)
            || (float)$value>$maximum || (float)$value<$minimum) throw new InvalidArgumentException('Invalid page.');
        return (int)$value;
    }
    /** Return a fixed JSON contract; controller owns emission, never a transport. */
    public function dispatch(string $action,array $server,array $session,array $query,string $raw): array
    {
        $method=$server['REQUEST_METHOD']??'';
        if (!in_array($action,['index','create','cancel'],true)) return self::reply(404,false,'Not found.',['code'=>'SCHEDULE_ROUTE_NOT_FOUND']);
        if ($method!==($action==='index'?'GET':'POST')) return self::reply(405,false,'Method not allowed.',['code'=>'METHOD_NOT_ALLOWED']);
        $actor=($this->administrator)();
        if (!is_array($actor) || !is_int($actor['id']??null) || $actor['id']<1 || ($actor['role']??null)!=='admin')
            return self::reply(403,false,'Administrator access required.',['code'=>'ADMIN_REQUIRED']);
        if ($method==='POST' && ($this->csrf)($server,$session)!==true)
            return self::reply(403,false,'Refresh the page and try again.',['code'=>'CSRF_INVALID']);
        try {
            if ($action==='index') {
                if (array_diff(array_keys($query),['after_id','limit'])) throw new InvalidArgumentException('Invalid page.');
                $after=self::integer($query['after_id']??'0',0,4294967295);
                $limit=self::integer($query['limit']??'50',1,100);
            } elseif ($query!==[]) throw new InvalidArgumentException('Unexpected query.');
            $queue=($this->queue)();
            if ($queue===null && $action==='index') return self::reply(200,true,'Scheduled email delivery is not configured.',[
                'configuration_available'=>false,'enrollment_available'=>false,'states'=>null,
                'automatic_retry_available'=>false,'delivery_confirmed'=>false]);
            if (!$queue instanceof ScheduledEmailQueue) return self::reply(503,false,'Scheduled email delivery is unavailable.',[
                'code'=>'SCHEDULED_EMAIL_UNAVAILABLE','automatic_retry'=>false]);
            if ($action==='index') {
                $states=$queue->states($actor['id'],$after,$limit);
                return self::reply(200,true,'Scheduled email queue loaded.',[
                    'configuration_available'=>true,'enrollment_available'=>true,'states'=>$states,
                    'next_after_id'=>$states===[]?$after:$states[count($states)-1]['id'],
                    'page_full'=>count($states)===$limit,'automatic_retry_available'=>false,'delivery_confirmed'=>false]);
            }
            if ($action==='create') {
                $required=['request_key','type','recipient','subject','message','scheduled_for'];
                $fields=self::body($raw,$server,[...$required,'template_type'],$required);
                $key=$fields['request_key'];unset($fields['request_key']);
                if (!is_string($key)) throw new InvalidArgumentException('Request key required.');
                $result=$queue->create($actor['id'],$fields,$key);
                return self::reply($result['replayed']?200:201,true,'Email enrolled for a single scheduled handoff.',[
                    ...$result,'automatic_retry'=>false,'delivery_confirmed'=>false]);
            }
            $fields=self::body($raw,$server,['id'],['id']);
            if (!is_int($fields['id']) || $fields['id']<1) throw new InvalidArgumentException('Schedule reference required.');
            return self::reply(200,true,'Pending email cancelled.',[
                ...$queue->cancel($actor['id'],$fields['id']),'automatic_retry'=>false,'delivery_confirmed'=>false]);
        } catch (InvalidArgumentException|JsonException) {
            return self::reply(422,false,'Review the schedule request fields.',['code'=>'SCHEDULE_INPUT_INVALID','automatic_retry'=>false]);
        } catch (ScheduledEmailQueueException) {
            return self::reply(409,false,'The schedule operation could not be confirmed. Refresh queue status before another action.',[
                'code'=>'SCHEDULE_OPERATION_UNCONFIRMED','automatic_retry'=>false]);
        } catch (Throwable) {
            return self::reply(503,false,'Scheduled email is temporarily unavailable. No automatic retry will run.',[
                'code'=>'SCHEDULED_EMAIL_UNAVAILABLE','automatic_retry'=>false]);
        }
    }
}
