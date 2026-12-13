<?php
define('DB_DRIVER', getenv('DB_DRIVER') ?: 'sqlite');
define('DB_PATH', __DIR__ . '/../database/paperflow.sqlite');

define('DB_HOST', 'localhost');
define('DB_NAME', 'paperflow');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

define('APP_BASE_URL', rtrim(getenv('APP_BASE_URL') ?: 'http://127.0.0.1:8000', '/'));
define('PASSWORD_RESET_LOG_PATH', __DIR__ . '/../storage/logs/password-reset.log');
