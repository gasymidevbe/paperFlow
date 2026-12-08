<?php
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/middleware/Authorization.php';
require_once __DIR__ . '/services/Validator.php';
require_once __DIR__ . '/services/UserService.php';
require_once __DIR__ . '/repositories/UserRepository.php';

Flight::route('GET /login', ['AuthController', 'showLogin']);
Flight::route('POST /login', ['AuthController', 'postLogin']);
Flight::route('POST /logout', ['AuthController', 'postLogout'])
    ->addMiddleware(Authorization::authenticated());

Flight::route('GET /', ['AuthController', 'showDashboard'])
    ->addMiddleware(Authorization::authenticated());

foreach (glob(__DIR__ . '/views/auth/*.html') ?: [] as $template) {
    $page = basename($template, '.html');
    if ($page === 'login') {
        continue;
    }

    $roleRestrictions = [
        'products' => 'gestionnaire',
        'orders' => 'gestionnaire',
        'reports' => 'gestionnaire',
        'analytics' => 'gestionnaire',
        'users' => 'administrateur',
        'security' => 'administrateur',
        'settings' => 'administrateur',
    ];

    $route = Flight::route('GET /' . $page . '.html', function () use ($page) {
        AuthController::showPage($page);
    });

    if (isset($roleRestrictions[$page])) {
        $route->addMiddleware(Authorization::minimumRole($roleRestrictions[$page]));
    } else {
        $route->addMiddleware(Authorization::authenticated());
    }
}

/*Flight::route('GET /register', ['AuthController', 'showRegister']);
Flight::route('POST /register', ['AuthController', 'postRegister']);
Flight::route('POST /api/validate/register', ['AuthController', 'validateRegisterAjax']);*/
