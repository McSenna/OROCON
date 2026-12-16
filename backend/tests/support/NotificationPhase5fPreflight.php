<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/FunctionalDatabase.php';
try {
    $pdo = oc05FunctionalDatabase();
    $identity = $pdo->query('SELECT @@port AS port, DATABASE() AS db, @@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
    $columns = $pdo->query("SELECT table_name,column_name,column_type,is_nullable,column_default
        FROM information_schema.columns WHERE table_schema=DATABASE()
        AND table_name IN ('notification_logs','scheduled_notifications') ORDER BY table_name,ordinal_position")->fetchAll(PDO::FETCH_ASSOC);
    $constraints = $pdo->query("SELECT table_name,index_name,non_unique,GROUP_CONCAT(column_name ORDER BY seq_in_index) AS columns_list
        FROM information_schema.statistics WHERE table_schema=DATABASE()
        AND table_name IN ('notification_logs','scheduled_notifications') GROUP BY table_name,index_name,non_unique")->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['identity'=>$identity,'columns'=>$columns,'indexes'=>$constraints],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR,"Isolated database preflight failed; database testing must stop.\n"); exit(1);
}
