<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
try {
    require_once __DIR__.'/FunctionalDatabase.php';
    $pdo=oc05FunctionalDatabase();
    $identity=$pdo->query('SELECT DATABASE() AS name,@@port AS port,@@datadir AS datadir,@@version AS version')->fetch(PDO::FETCH_ASSOC);
    $sources=$pdo->query('SELECT record_source,COUNT(*) AS count FROM residents GROUP BY record_source')->fetchAll(PDO::FETCH_ASSOC);
    $official=(int)$pdo->query("SELECT COUNT(*) FROM residents WHERE record_source='existing_system'")->fetchColumn();
    $ip='ip:'.hash('sha256','127.0.0.1');
    $q=$pdo->prepare("SELECT COUNT(*) FROM rate_limit_events WHERE scope='registration_submit' AND subject_key=:ip AND created_at>=DATE_SUB(NOW(),INTERVAL 3600 SECOND)");$q->execute(['ip'=>$ip]);$used=(int)$q->fetchColumn();
    $tables=$pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
    $counts=[];
    foreach ($tables as $table) {
        if (!preg_match('/^[a-zA-Z0-9_]+$/D',$table)) throw new RuntimeException('Unsafe table identifier.');
        $counts[$table]=(int)$pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn();
    }
    echo json_encode(['database'=>['host'=>'127.0.0.1']+$identity,'resident_sources'=>$sources,'existing_system_records'=>$official,'registration_ip_budget_used'=>$used,'registration_ip_budget_required'=>4,'table_counts'=>$counts,'all_queries'=>'SELECT_only'],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
    if ($official!==0 || $used>6) { fwrite(STDERR,"Safety prerequisite refused: official-source records present or natural registration budget insufficient. No mutation authorized by this helper.\n");exit(2); }
} catch (Throwable $e) { fwrite(STDERR,"Phase 7C SELECT-only preflight refused; stop. Raw diagnostics suppressed.\n");exit(1); }
