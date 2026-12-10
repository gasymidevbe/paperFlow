<?php
define('DB_DRIVER', getenv('DB_DRIVER') ?: 'sqlite');
define('DB_PATH', __DIR__ . '/../database/paperflow.sqlite');

define('DB_HOST', 'localhost');
define('DB_NAME', 'paperflow');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');
