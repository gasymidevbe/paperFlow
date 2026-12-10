<?php
class Validator {

  public static function normalizeTelephone($tel) {
    return preg_replace('/\s+/', '', trim((string)$tel));
  }

  public static function validateRegister(array $input, UserRepository $repo = null) {
    $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
    $email = is_string($input['email'] ?? null) ? trim($input['email']) : '';
    $password = is_string($input['password'] ?? null) ? $input['password'] : '';
    $passwordConfirm = is_string($input['password_confirm'] ?? null) ? $input['password_confirm'] : '';
    $values = ['name' => $name, 'email' => $email];
    $errors = [];

    if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
      $errors[] = 'Le nom complet doit contenir entre 2 et 150 caractères.';
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
      $errors[] = 'Saisissez une adresse e-mail valide.';
    } elseif ($repo && $repo->emailExists($email)) {
      $errors[] = 'Cette adresse e-mail est déjà utilisée.';
    }

    if (strlen($password) < 8) {
      $errors[] = 'Le mot de passe doit contenir au moins 8 caractères.';
    }

    if ($password !== $passwordConfirm) {
      $errors[] = 'Les mots de passe ne correspondent pas.';
    }

    return [
      'ok' => $errors === [],
      'errors' => $errors,
      'values' => $values,
    ];
  }
}
