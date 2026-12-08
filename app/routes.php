<?php
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/services/Validator.php';
require_once __DIR__ . '/services/UserService.php';
require_once __DIR__ . '/repositories/UserRepository.php';

Flight::route('GET /login', ['AuthController', 'showLogin']);
Flight::route('POST /login', ['AuthController', 'postLogin']);

Flight::route('GET /', ['AuthController', 'showDashboard']);

foreach (glob(__DIR__ . '/views/auth/*.html') ?: [] as $template) {
    $page = basename($template, '.html');
    if ($page === 'login') {
        continue;
    }

    Flight::route('GET /' . $page . '.html', function () use ($page) {
        AuthController::showPage($page);
    });
}

/*Flight::route('GET /register', ['AuthController', 'showRegister']);
Flight::route('POST /register', ['AuthController', 'postRegister']);
Flight::route('POST /api/validate/register', ['AuthController', 'validateRegisterAjax']);*/
