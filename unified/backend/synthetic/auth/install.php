<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || realpath((string)($_SERVER['SCRIPT_FILENAME']??''))!==__FILE__ || array_slice($argv,1)!==['--install-approved-synthetic-auth-version']) {
    fwrite(STDERR,"Explicit CLI synthetic auth-version installation required.\n");exit(1);
}
require_once __DIR__.'/../../tests/support/FunctionalDatabase.php';
$stage='identity';
try {
    oc05FunctionalDatabase();
    // Existing isolated administrative connection, fixed to the approved target.
    // The normal functional account has no ALTER grant; no grants are changed.
    $pdo=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',getenv('OROCONNECT_SNAPSHOT_DB_USER')?:'root',(string)(getenv('OROCONNECT_SNAPSHOT_DB_PASS')?:''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $identity=$pdo->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
    if ($identity['db']!=='oroconnect_func_test' || (int)$identity['port']!==3307 || strtolower(str_replace('\\','/',$identity['datadir']))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/') throw new RuntimeException();
    $version=(string)$pdo->query('SELECT VERSION()')->fetchColumn();
    if (!str_starts_with($version,'10.4.32-MariaDB')) throw new RuntimeException();
    $stage='proposal-match';
    $sql=file_get_contents(__DIR__.'/auth_version.sql');
    preg_match('/```sql\s*(.*?)```/s',file_get_contents(__DIR__.'/../../../docs/security/phase5g2-global-session-revocation-proposal.md'),$match);
    if (preg_replace('/\s+/','',trim($sql))!==preg_replace('/\s+/','',trim($match[1]??''))) throw new RuntimeException();
    if ((int)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name='auth_version'")->fetchColumn()!==0) {
        fwrite(STDERR,"auth_version already exists; no DDL executed. Repetition refused.\n");exit(1);
    }
    $columns=$pdo->query("SELECT column_name FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' ORDER BY ordinal_position")->fetchAll(PDO::FETCH_COLUMN);
    foreach($columns as $name) if (!preg_match('/^[a-zA-Z0-9_]+$/D',$name)) throw new RuntimeException();
    $projection=implode(',',array_map(static fn(string $name): string=>'`'.$name.'`',$columns));
    $before=hash('sha256',serialize($pdo->query('SELECT '.$projection.' FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)));
    $stage='approved-alter';$pdo->exec($sql);
    $stage='preservation';
    $after=hash('sha256',serialize($pdo->query('SELECT '.$projection.' FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)));
    if (!hash_equals($before,$after) || (int)$pdo->query('SELECT COUNT(*) FROM users WHERE auth_version<>0')->fetchColumn()!==0) throw new RuntimeException();
    echo "Approved single synthetic auth_version ALTER installed. MariaDB ",$version,". Existing account content preserved; all initial versions zero.\n";
} catch (Throwable $e) {
    fwrite(STDERR,'Synthetic auth-version installation refused/failed at '.$stage."; no fallback or additional migration attempted.\n");exit(1);
}
