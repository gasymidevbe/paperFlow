<?php
class AuthController {

  public static function showDashboard() {
    if (!self::requireAuthentication()) {
      return;
    }

    $role = (string)($_SESSION['user_role'] ?? '');
    if (!in_array($role, ['administrateur', 'admin'], true)) {
      Flight::redirect(self::homePathForRole($role), 303);
      return;
    }

    $orders = OrderController::getTodaysOrders();
    $pendingOrders = OrderController::getPendingOrders();
    Flight::render('auth/dashboard/home', [
      'orders' => $orders,
      'pendingOrders' => $pendingOrders,
      'today' => date('d/m/Y'),
      'orderCount' => count($orders),
      'orderTotal' => array_sum(array_column($orders, 'total_amount')),
    ]);
  }

  public static function showPage($page) {
    if (!self::requireAuthentication()) {
      return;
    }

    Flight::render('auth/' . $page);
  }

  public static function showLogin() {
    if (self::isAuthenticated()) {
      Flight::redirect('/');
      return;
    }

    self::renderLogin();
  }

  public static function postLogin() {
    $data = Flight::request()->data->getData();
    $csrfToken = $data['csrf_token'] ?? '';

    if (!self::hasValidCsrfToken($csrfToken)) {
      unset($_SESSION['csrf_token']);
      http_response_code(400);
      self::renderLogin('Le formulaire a expiré. Rechargez la page et réessayez.');
      return;
    }

    $email = trim((string)($data['email'] ?? ''));
    $password = (string)($data['password'] ?? '');
    $service = new UserService(new UserRepository(Flight::db()));
    $user = $service->authenticate($email, $password);

    if ($user === null) {
      self::renderLogin('Adresse e-mail ou mot de passe incorrect.');
      return;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['user_role'] = $user['role'];
    unset($_SESSION['csrf_token']);

    Flight::redirect(self::homePathForRole($user['role']), 303);
  }

  public static function postLogout() {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
      $params = session_get_cookie_params();
      setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
      );
    }

    session_destroy();
    Flight::redirect('/login', 303);
  }

  public static function showRegister() {
    self::renderRegister();
  }

  public static function validateRegisterAjax() {
    header('Content-Type: application/json; charset=utf-8');

    try {
      $pdo  = Flight::db();
      $repo = new UserRepository($pdo);

      $input = Flight::request()->data->getData();

      $res = Validator::validateRegister($input, $repo);

      Flight::json([
        'ok' => $res['ok'],
        'errors' => $res['errors'],
        'values' => $res['values'],
      ]);
    } catch (Throwable $e) {
      error_log('Registration validation failed: ' . $e->getMessage());
      http_response_code(500);
      Flight::json([
        'ok' => false,
        'errors' => ['_global' => 'Erreur serveur lors de la validation.'],
        'values' => []
      ]);
    }
  }

  public static function postRegister() {
    $data = Flight::request()->data->getData();
    $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
    $email = is_string($data['email'] ?? null) ? trim($data['email']) : '';

    if (!self::hasValidCsrfToken($data['csrf_token'] ?? null)) {
      unset($_SESSION['csrf_token']);
      Flight::response()->status(400);
      self::renderRegister('Le formulaire a expiré. Rechargez la page et réessayez.', $name, $email);
      return;
    }

    $repo = new UserRepository(Flight::db());
    $res = Validator::validateRegister($data, $repo);

    if (!$res['ok']) {
      Flight::response()->status(422);
      self::renderRegister(implode(' ', $res['errors']), $res['values']['name'], $res['values']['email']);
      return;
    }

    $service = new UserService($repo);
    $service->register($res['values'], $data['password']);
    unset($_SESSION['csrf_token']);
    self::renderRegister('', '', '', true);
  }

  private static function requireAuthentication() {
    if (self::isAuthenticated()) {
      return true;
    }

    Flight::redirect('/login');
    return false;
  }

  private static function isAuthenticated() {
    return isset($_SESSION['user_id']);
  }

  private static function homePathForRole($role) {
    if (in_array($role, ['administrateur', 'admin'], true)) {
      return '/';
    }

    if ($role === 'gestionnaire') {
      return '/products.html';
    }

    return '/order-form.html';
  }

  private static function renderLogin($error = '') {
    if (!isset($_SESSION['csrf_token'])) {
      $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    Flight::render('auth/login', [
      'csrfToken' => $_SESSION['csrf_token'],
      'error' => $error,
    ]);
  }

  private static function renderRegister($error = '', $name = '', $email = '', $success = false) {
    if (!isset($_SESSION['csrf_token'])) {
      $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    Flight::render('auth/inscription', [
      'csrfToken' => $_SESSION['csrf_token'],
      'error' => $error,
      'name' => $name,
      'email' => $email,
      'success' => $success,
    ]);
  }

  private static function hasValidCsrfToken($token) {
    return is_string($token)
      && isset($_SESSION['csrf_token'])
      && hash_equals($_SESSION['csrf_token'], $token);
  }
}
