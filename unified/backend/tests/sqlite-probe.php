<?php
echo json_encode(PDO::getAvailableDrivers(), JSON_THROW_ON_ERROR), PHP_EOL;
