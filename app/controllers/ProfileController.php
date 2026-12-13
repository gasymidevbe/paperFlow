<?php
class ProfileController {
  public static function show() {
    self::render();
  }

  public static function showPasswordForm() {
    self::ensureCsrfToken();
    Flight::render('auth/profile-password', [
      'csrfToken' => $_SESSION['profile_csrf_token'],
      'errors' => [],
    ]);
  }

  public static function updateDetails() {
    $data = Flight::request()->data->getData();
    if (!self::hasValidCsrfToken($data['csrf_token'] ?? null)) {
      http_response_code(400);
      self::render(['_global' => 'Le formulaire a expiré. Rechargez la page et réessayez.']);
      return;
    }

    $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
    $email = is_string($data['email'] ?? null) ? trim($data['email']) : '';
    $errors = [];

    if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
      $errors['name'] = 'Le nom doit contenir entre 2 et 150 caractères.';
    }
    if ($email === '' || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
      $errors['email'] = 'Saisissez une adresse e-mail valide.';
    }

    $repository = new UserRepository(Flight::db());
    $userId = (int)$_SESSION['user_id'];
    if ($errors === [] && $repository->emailExistsForOtherUser($email, $userId)) {
      $errors['email'] = 'Cette adresse e-mail est déjà utilisée.';
    }
    if ($errors !== []) {
      Flight::response()->status(422);
      self::render($errors, ['name' => $name, 'email' => $email]);
      return;
    }

    try {
      if (!$repository->updateProfile($userId, $name, $email)) {
        ErrorController::showNotFound('Ce compte n’existe plus.');
        return;
      }
    } catch (PDOException $exception) {
      $isUniqueConflict = $exception->getCode() === '23000'
        && str_contains(strtolower($exception->getMessage()), 'email');
      if (!$isUniqueConflict) {
        throw $exception;
      }
      Flight::response()->status(409);
      self::render(
        ['email' => 'Cette adresse e-mail est déjà utilisée.'],
        ['name' => $name, 'email' => $email]
      );
      return;
    }

    $_SESSION['user_name'] = $name;
    Flight::redirect('/profile?success=details', 303);
  }

  public static function changePassword() {
    $data = Flight::request()->data->getData();
    if (!self::hasValidCsrfToken($data['csrf_token'] ?? null)) {
      http_response_code(400);
      self::renderPasswordForm(['_global' => 'Le formulaire a expiré. Rechargez la page et réessayez.']);
      return;
    }

    $currentPassword = is_string($data['current_password'] ?? null) ? $data['current_password'] : '';
    $newPassword = is_string($data['new_password'] ?? null) ? $data['new_password'] : '';
    $passwordConfirm = is_string($data['password_confirm'] ?? null) ? $data['password_confirm'] : '';
    $errors = [];

    $repository = new UserRepository(Flight::db());
    $user = $repository->findById((int)$_SESSION['user_id']);
    if ($user === null) {
      ErrorController::showNotFound('Ce compte n’existe plus.');
      return;
    }
    if (!password_verify($currentPassword, $user['password'])) {
      $errors['current_password'] = 'Le mot de passe actuel est incorrect.';
    }
    if (strlen($newPassword) < 8) {
      $errors['new_password'] = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
    }
    if ($newPassword !== $passwordConfirm) {
      $errors['password_confirm'] = 'Les mots de passe ne correspondent pas.';
    }
    if ($errors !== []) {
      Flight::response()->status(422);
      self::renderPasswordForm($errors);
      return;
    }

    if (!$repository->updatePassword((int)$user['id'], password_hash($newPassword, PASSWORD_DEFAULT))) {
      ErrorController::showNotFound('Ce compte n’existe plus.');
      return;
    }

    session_regenerate_id(true);
    Flight::redirect('/profile?success=password', 303);
  }

  private static function render(array $errors = [], array $values = []) {
    self::ensureCsrfToken();
    $repository = new UserRepository(Flight::db());
    $user = $repository->findById((int)$_SESSION['user_id']);
    if ($user === null) {
      ErrorController::showNotFound('Ce compte n’existe plus.');
      return;
    }

    Flight::render('auth/profile', [
      'user' => $user,
      'values' => $values + ['name' => $user['name'], 'email' => $user['email']],
      'errors' => $errors,
      'csrfToken' => $_SESSION['profile_csrf_token'],
      'success' => is_string($_GET['success'] ?? null) ? $_GET['success'] : '',
    ]);
  }

  private static function renderPasswordForm(array $errors = []) {
    self::ensureCsrfToken();
    Flight::render('auth/profile-password', [
      'csrfToken' => $_SESSION['profile_csrf_token'],
      'errors' => $errors,
    ]);
  }

  private static function ensureCsrfToken() {
    if (!isset($_SESSION['profile_csrf_token'])) {
      $_SESSION['profile_csrf_token'] = bin2hex(random_bytes(32));
    }
  }

  private static function hasValidCsrfToken($token) {
    return is_string($token)
      && isset($_SESSION['profile_csrf_token'])
      && hash_equals($_SESSION['profile_csrf_token'], $token);
  }
}
