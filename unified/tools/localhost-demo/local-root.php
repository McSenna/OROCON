<?php
declare(strict_types=1);
// Private local-demo folder; must stay in step with local-root.cjs.
// Windows keeps %TEMP%; elsewhere a persistent per-user state folder is used
// because /tmp is often wiped at boot.
return PHP_OS_FAMILY==='Windows'
    ? sys_get_temp_dir().'/oroconnect-unified-local-demo'
    : ((getenv('XDG_STATE_HOME')?:(getenv('HOME')?:throw new RuntimeException('HOME is not set.')).'/.local/state').'/oroconnect-unified-local-demo');
