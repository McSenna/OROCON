<?php
// Copy to ignored security.local.php for explicit local development only.
// Production: export OROCONNECT_ENV=production plus actual HTTPS API/admin
// origins and exact trusted proxy IPs. Do not deploy the development file.
return ['environment'=>'development','api_origin'=>'http://localhost','cors_origins'=>['http://localhost:5173'],'trusted_proxies'=>[]];
