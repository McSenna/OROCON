<?php
declare(strict_types=1);
require_once __DIR__.'/UnifiedDevelopment.php';
/** No retired lab, XAMPP, root-user or production fallback. */
function getDatabase():PDO{return UnifiedDevelopment::database();}
