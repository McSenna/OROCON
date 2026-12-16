<?php
declare(strict_types=1);
require_once __DIR__.'/../Profile.php';
echo json_encode(Module01AProfile::db()->query('SELECT user_id AS user,verification_log_id AS log FROM registration_intakes WHERE user_id IS NOT NULL ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC),JSON_THROW_ON_ERROR);
