<?php
class AuthController {

  public static function showDashboard() {
    if (!self::requireAuthentication()) {
      return;
    }

    Flight::render('auth/index');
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

    Flight::redirect('/');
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
    Flight::render('auth/register', [
      'values' => ['nom'=>'','prenom'=>'','email'=>'','telephone'=>''],
      'errors' => ['nom'=>'','prenom'=>'','email'=>'','password'=>'','confirm_password'=>'','telephone'=>''],
      'success' => false
    ]);
  }

  public static function validateRegisterAjax() {
    header('Content-Type: application/json; charset=utf-8');

    try {
      $pdo  = Flight::db();
      $repo = new UserRepository($pdo);

      $req = Flight::request();

      $input = [
        'nom' => $req->data->nom,
        'prenom' => $req->data->prenom,
        'email' => $req->data->email,
        'password' => $req->data->password,
        'confirm_password' => $req->data->confirm_password,
        'telephone' => $req->data->telephone,
      ];

      $res = Validator::validateRegister($input, $repo);

      Flight::json([
        'ok' => $res['ok'],
        'errors' => $res['errors'],
        'values' => $res['values'],
      ]);
    } catch (Throwable $e) {
      http_response_code(500);
      Flight::json([
        'ok' => false,
        'errors' => ['_global' => 'Erreur serveur lors de la validation.'],
        'values' => []
      ]);
    }
  }

  public static function postRegister() {
    $pdo  = Flight::db();
    $repo = new UserRepository($pdo);
    $svc  = new UserService($repo);

    $req = Flight::request();

    $input = [
      'nom' => $req->data->nom,
      'prenom' => $req->data->prenom,
      'email' => $req->data->email,
      'password' => $req->data->password,
      'confirm_password' => $req->data->confirm_password,
      'telephone' => $req->data->telephone,
    ];

    $res = Validator::validateRegister($input, $repo);

    if ($res['ok']) {
      $svc->register($res['values'], (string)$input['password']);
      Flight::render('auth/register', [
        'values' => ['nom'=>'','prenom'=>'','email'=>'','telephone'=>''],
        'errors' => ['nom'=>'','prenom'=>'','email'=>'','password'=>'','confirm_password'=>'','telephone'=>''],
        'success' => true
      ]);
      return;
    }

    Flight::render('auth/register', [
      'values' => $res['values'],
      'errors' => $res['errors'],
      'success' => false
    ]);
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

  private static function renderLogin($error = '') {
    if (!isset($_SESSION['csrf_token'])) {
      $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    Flight::render('auth/login', [
      'csrfToken' => $_SESSION['csrf_token'],
      'error' => $error,
    ]);
  }

  private static function hasValidCsrfToken($token) {
    return is_string($token)
      && isset($_SESSION['csrf_token'])
      && hash_equals($_SESSION['csrf_token'], $token);
  }
}
