<?php
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/ErrorController.php';
require_once __DIR__ . '/controllers/EmployeeController.php';
require_once __DIR__ . '/controllers/CustomerController.php';
require_once __DIR__ . '/controllers/ProductController.php';
require_once __DIR__ . '/controllers/OrderController.php';
require_once __DIR__ . '/controllers/ProfileController.php';
require_once __DIR__ . '/middleware/Authorization.php';
require_once __DIR__ . '/services/Validator.php';
require_once __DIR__ . '/services/PasswordResetService.php';
require_once __DIR__ . '/services/OrderStatusTransition.php';
require_once __DIR__ . '/services/TableSort.php';
require_once __DIR__ . '/services/UserService.php';
require_once __DIR__ . '/repositories/UserRepository.php';

Flight::map('notFound', function () {
    ErrorController::showNotFound();
});
Flight::map('halt', function ($code = 200, $message = '', $actuallyExit = true) {
    if ($code === 403) {
        ErrorController::showForbidden();
        if ($actuallyExit) {
            exit();
        }
        return;
    }

    if (Flight::response()->getHeader('Cache-Control') === null) {
        Flight::response()->cache(0);
    }

    Flight::response()
        ->clearBody()
        ->status($code)
        ->write($message)
        ->send();
    if ($actuallyExit) {
        exit();
    }
});

Flight::route('GET /login', ['AuthController', 'showLogin']);
Flight::route('POST /login', ['AuthController', 'postLogin']);
Flight::route('GET /forgot-password', ['AuthController', 'showForgotPassword']);
Flight::route('POST /forgot-password', ['AuthController', 'postForgotPassword']);
Flight::route('GET /reset-password', ['AuthController', 'showResetPassword']);
Flight::route('POST /reset-password', ['AuthController', 'postResetPassword']);
Flight::route('POST /logout', ['AuthController', 'postLogout'])
    ->addMiddleware(Authorization::authenticated());

Flight::route('GET /register', ['AuthController', 'showRegister']);
Flight::route('POST /register', ['AuthController', 'postRegister']);

Flight::route('GET /', ['AuthController', 'showDashboard'])
    ->addMiddleware(Authorization::authenticated());
Flight::route('GET /dashboard.html', ['AuthController', 'showDashboard'])
    ->addMiddleware(Authorization::authenticated());
Flight::route('GET /profile', ['ProfileController', 'show'])
    ->addMiddleware(Authorization::authenticated());
Flight::route('GET /profile/password', ['ProfileController', 'showPasswordForm'])
    ->addMiddleware(Authorization::authenticated());
Flight::route('POST /profile', ['ProfileController', 'updateDetails'])
    ->addMiddleware(Authorization::authenticated());
Flight::route('POST /profile/password', ['ProfileController', 'changePassword'])
    ->addMiddleware(Authorization::authenticated());
Flight::route('GET /employees.html', ['EmployeeController', 'index'])
    ->addMiddleware(Authorization::minimumRole('administrateur'));
Flight::route('GET /employee-details.html', ['EmployeeController', 'details'])
    ->addMiddleware(Authorization::minimumRole('administrateur'));
Flight::route('POST /employees/role', ['EmployeeController', 'updateRole'])
    ->addMiddleware(Authorization::minimumRole('administrateur'));

Flight::route('GET /customers.html', ['CustomerController', 'index'])
    ->addMiddleware(Authorization::minimumRole('administrateur'));
Flight::route('GET /customer-form.html', ['CustomerController', 'form'])
    ->addMiddleware(Authorization::minimumRole('administrateur'));
Flight::route('POST /customers', ['CustomerController', 'save'])
    ->addMiddleware(Authorization::minimumRole('administrateur'));
Flight::route('GET /customer-details.html', ['CustomerController', 'details'])
    ->addMiddleware(Authorization::minimumRole('administrateur'));
Flight::route('POST /customers/delete', ['CustomerController', 'delete'])
    ->addMiddleware(Authorization::minimumRole('administrateur'));
Flight::route('GET /products.html', ['ProductController', 'index'])
    ->addMiddleware(Authorization::minimumRole('gestionnaire'));
Flight::route('GET /product-details.html', ['ProductController', 'details'])
    ->addMiddleware(Authorization::minimumRole('gestionnaire'));
Flight::route('GET /product-form.html', ['ProductController', 'form'])
    ->addMiddleware(Authorization::minimumRole('gestionnaire'));
Flight::route('POST /products', ['ProductController', 'save'])
    ->addMiddleware(Authorization::minimumRole('gestionnaire'));
Flight::route('POST /products/delete', ['ProductController', 'delete'])
    ->addMiddleware(Authorization::minimumRole('gestionnaire'));
Flight::route('GET /order-list.html', ['OrderController', 'index'])
    ->addMiddleware(Authorization::minimumRole('gestionnaire'));
Flight::route('GET /order-details.html', ['OrderController', 'details'])
    ->addMiddleware(Authorization::minimumRole('gestionnaire'));
Flight::route('GET /order-form.html', ['OrderController', 'form'])
    ->addMiddleware(Authorization::authenticated());
Flight::route('POST /orders', ['OrderController', 'save'])
    ->addMiddleware(Authorization::authenticated());
Flight::route('POST /orders/delete', ['OrderController', 'delete'])
    ->addMiddleware(Authorization::minimumRole('gestionnaire'));

foreach (glob(__DIR__ . '/views/auth/*.html') ?: [] as $template) {
    $page = basename($template, '.html');
    if (in_array($page, ['login', 'index', 'home', 'forgot-password', 'reset-password', 'profile', 'profile-password', 'employees', 'employee-details', 'customers', 'customer-list', 'customer-form', 'products', 'product-list', 'product-form', 'orders', 'order-list', 'order-form', 'order-details'], true)) {
        continue;
    }

    $roleRestrictions = [
        'reports' => 'administrateur',
        'analytics' => 'administrateur',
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
        $route->addMiddleware(Authorization::minimumRole('administrateur'));
    }
}

/*Flight::route('GET /register', ['AuthController', 'showRegister']);
Flight::route('POST /register', ['AuthController', 'postRegister']);
Flight::route('POST /api/validate/register', ['AuthController', 'validateRegisterAjax']);*/
