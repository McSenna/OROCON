<?php
declare(strict_types=1);
require_once __DIR__.'/support/FunctionalDatabase.php';
$pdo=oc05FunctionalDatabase();
$s=$pdo->query("SELECT column_type,is_nullable,column_default FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name='auth_version'");
$column=$s->fetch(PDO::FETCH_ASSOC);
if (!$column || !preg_match('/^bigint(?:\(20\))? unsigned$/',$column['column_type']) || $column['is_nullable']!=='NO' || (string)$column['column_default']!=='0') {
    fwrite(STDERR,"FAIL: approved synthetic credential-version column is absent or incompatible.\n");exit(1);
}
echo "3 actual credential-version schema checks passed.\n";
