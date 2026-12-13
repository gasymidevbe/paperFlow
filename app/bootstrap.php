<?php
require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('paperflow_session');
    session_set_cookie_params(array(
        'httponly' => true,
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/'
    ));
    session_start();
}

$pdoOptions = array(
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
);

if (DB_DRIVER === 'sqlite') {
    $pdoDsn = 'sqlite:' . DB_PATH;
    $pdoUser = null;
    $pdoPassword = null;
} elseif (DB_DRIVER === 'mysql') {
    $pdoDsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    $pdoUser = DB_USER;
    $pdoPassword = DB_PASS;
} else {
    throw new RuntimeException('DB_DRIVER must be either "sqlite" or "mysql".');
}

Flight::register('db', 'PDO', array($pdoDsn, $pdoUser, $pdoPassword, $pdoOptions), function (PDO $pdo) {
    if (DB_DRIVER === 'sqlite') {
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
});

require_once __DIR__ . '/DatabaseMigrator.php';
DatabaseMigrator::migratePasswordReset(Flight::db());
DatabaseMigrator::migrateRoleIds(Flight::db());
DatabaseMigrator::migrateOrderStatuses(Flight::db());
DatabaseMigrator::migrateOrderStatusHistory(Flight::db());

Flight::set('flight.views.path', __DIR__ . '/views');
Flight::set('flight.views.extension', '.html');

require_once __DIR__ . '/routes.php';
