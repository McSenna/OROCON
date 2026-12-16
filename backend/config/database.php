<?php
declare(strict_types=1);
require_once __DIR__.'/../integration/Profile.php';
/** Isolated copy only: no production/default connection target. */
function getDatabase():PDO{return Module01AProfile::db();}
