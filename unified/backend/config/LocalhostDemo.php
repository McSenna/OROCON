<?php
declare(strict_types=1);

/** Explicit XAMPP demo binding. This is never a production configuration. */
final class LocalhostDemo
{
    public static function active(array $c): bool
    { return ($c['localhost_demo'] ?? null) === true; }

    public static function validate(array $c): void
    {
        $root=realpath($c['private_root']??'');
        $data=realpath($c['private_datadir']??'');
        if (($c['environment']??null)!=='isolated-development'
            || ($c['production_enabled']??null)!==false || ($c['provider_dispatch_enabled']??null)!==false
            || ($c['mail_transport']??null)!=='fake' || ($c['db_host']??null)!=='127.0.0.1'
            || ($c['db_port']??null)!==3306
            // Local schemas only: tools/localhost-demo's database, or a fresh
            // import of backend/sql/oroconnect_complete_schema.sql. Never production.
            || !in_array($c['db_name']??null,['oroconnect_local_demo','oroconnect_db'],true)
            || ($c['db_user']??null)!=='oc_local_demo' || strlen($c['db_password']??'')<24
            || !$root || !$data || is_link($c['private_root']) || is_link($c['private_datadir'])
            || str_contains(strtolower(str_replace('\\','/',$root)),'/htdocs/')
            || !str_contains(str_replace('\\','/',$root),'/oroconnect-unified-local-demo')
            || !preg_match('/^[a-f0-9]{64}$/D',$c['review_key']??'')
            || isset($c['_official_release']) || isset($c['official_release'])
            || isset($c['assistant_provider']) || isset($c['synthetic_approval'])) {
            throw new RuntimeException('LOCALHOST_DEMO_BINDING_REQUIRED');
        }
        // A process must explicitly pin the private configuration. HTTP input
        // cannot select a schema, account, provider or configuration file.
        $path=getenv('OROCONNECT_UNIFIED_CONFIG');$pin=getenv('OROCONNECT_UNIFIED_CONFIG_SHA256');
        if (!is_string($path)||!is_file($path)||is_link($path)||!is_string($pin)
            || !hash_equals(hash_file('sha256',$path),$pin)
            || realpath(dirname($path))!==$root) throw new RuntimeException('LOCALHOST_DEMO_CONFIG_PIN_REQUIRED');
    }
}
