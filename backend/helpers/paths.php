<?php

declare(strict_types=1);

/**
 * Resolve the base upload directory for the current backend process.
 * Production requires separately configured canonical private storage.
 * Test runners retain their own override; local requests use backend/uploads.
 */
function oroconnect_uploads_root(): string
{
    $linuxProfile=getenv('OROCONNECT_LINUX_ACCEPTANCE_PROFILE');
    if (($linuxProfile!==false && $linuxProfile!=='') || defined('OROCONNECT_LINUX_ACCEPTANCE_ACTIVE')) {
        require_once __DIR__.'/../staging/LinuxAcceptanceBootstrap.php';
        return LinuxAcceptanceBootstrap::uploadsRoot();
    }
    if (in_array(strtolower(trim((string)getenv('OROCONNECT_ENV'))),['production','prod'],true)) {
        $configured=(string)getenv('OROCONNECT_UPLOAD_ROOT');
        $resolved=$configured!==''?realpath($configured):false;
        $testRoot=getenv('OROCONNECT_TEST_UPLOAD_ROOT');
        if (($testRoot!==false && $testRoot!=='') || defined('OROCONNECT_STAGING_ACTIVE')
            || defined('OROCONNECT_LOCAL_APACHE_ACTIVE')) throw new RuntimeException('Production storage profile conflict.');
        $public=$_SERVER['DOCUMENT_ROOT']??'';
        $public=is_string($public) && $public!==''?realpath($public):false;
        $root=oroconnect_validate_production_upload_root($configured,$resolved?:'',realpath(dirname(__DIR__))?:'',$public?:'');
        if (!is_dir($root) || !is_readable($root) || !is_writable($root)) throw new RuntimeException('Production storage unavailable.');
        return $root;
    }
    $override = trim((string) getenv('OROCONNECT_TEST_UPLOAD_ROOT'));
    if ($override !== '') {
        return rtrim($override, '\\/');
    }

    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
}

/** Pure path contract; resolved values must be supplied by the trusted runtime. */
function oroconnect_validate_production_upload_root(string $configured,string $resolved,string $backend,string $public): string
{
    $paths=[];
    foreach ([$configured,$resolved,$backend,$public] as $path) {
        $path=str_replace('\\','/',$path);
        if ($path==='' || preg_match('/[\x00-\x1f]/',$path) || str_contains($path,'..')
            || (!str_starts_with($path,'/') && !preg_match('#^[A-Za-z]:/#D',$path))) throw new RuntimeException('Production storage identity unavailable.');
        $paths[]=rtrim($path,'/');
    }
    [$configured,$resolved,$backend,$public]=$paths;
    if ($configured!==$resolved) throw new RuntimeException('Production storage alias refused.');
    foreach ([$backend,$public] as $protected) {
        if ($resolved===$protected || str_starts_with($resolved,$protected.'/') || str_starts_with($protected,$resolved.'/')) {
            throw new RuntimeException('Production storage must be separate from application and public files.');
        }
    }
    return $resolved;
}

/** Return a subdirectory of the current process's upload root. */
function oroconnect_upload_dir(string $subdirectory): string
{
    $subdirectory = trim($subdirectory, '\\/');
    validateUploadPathSegment($subdirectory);

    return oroconnect_uploads_root() . DIRECTORY_SEPARATOR
        . str_replace('/', DIRECTORY_SEPARATOR, $subdirectory);
}

function validateUploadPathSegment(string $part): void
{
    if ($part === '' || str_contains($part, '..') || str_contains($part, '\\')) {
        throw new RuntimeException('Invalid upload directory segment.');
    }
}
