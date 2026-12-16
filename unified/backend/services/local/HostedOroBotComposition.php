<?php
declare(strict_types=1);
require_once __DIR__.'/HostedOroBotAdmission.php';

/** Private JSON composition for the existing official model, never executable configuration. */
final class HostedOroBotComposition
{
    public const INSTALLATION='cb259c364687b24edf81f4d7ed15700ba402c80f17fba9be859a0e4fd2e795fe';
    public const SERVER='1af2c02c89d4cc5357cc4a55f8c60458bbdc8efdc18efbb31e24652ff675d3d5';
    public const LOCK='/var/lib/oroconnect/release-20261208-r1/ai-lock';

    public static function factory(string $raw,string $releasePin):Closure
    {
        $v=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        if(!is_array($v))throw new RuntimeException('HOSTED_OROBOT_PRIVATE_BINDING_REQUIRED');
        $keys=array_keys($v);sort($keys);
        $expected=['schema','release_approval_sha256','guard_sha256','installed_manifest_sha256','server_sha256','lock_directory'];sort($expected);
        if($keys!==$expected||($v['schema']??null)!=='oroconnect.hosted-orobot-factory.v1'
            ||!preg_match('/^[a-f0-9]{64}$/D',$releasePin)||($v['release_approval_sha256']??null)!==$releasePin
            ||!is_string($v['guard_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$v['guard_sha256'])
            ||$v['installed_manifest_sha256']!==self::INSTALLATION||$v['server_sha256']!==self::SERVER||$v['lock_directory']!==self::LOCK)
            throw new RuntimeException('HOSTED_OROBOT_PRIVATE_BINDING_REQUIRED');
        return static function(int $actor)use($v):array{
            if($actor<1)throw new RuntimeException('LOCAL_ACTOR_REQUIRED');
            $admission=new HostedOroBotAdmission($v['guard_sha256'],$v['installed_manifest_sha256'],$v['server_sha256']);
            return ['guard'=>new LocalAiJobGuard($v['lock_directory']),'admission'=>Closure::fromCallable($admission)];
        };
    }
}
