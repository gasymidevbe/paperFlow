<?php

class Authorization {
  private const ROLE_LEVELS = [
    'utilisateur' => 1,
    'customer' => 1,
    'gestionnaire' => 2,
    'administrateur' => 3,
    'admin' => 3,
  ];

  public static function authenticated() {
    return function () {
      if (!isset($_SESSION['user_id'])) {
        Flight::redirect('/login', 303);
        return false;
      }

      return true;
    };
  }

  public static function roles(array $allowedRoles) {
    return function () use ($allowedRoles) {
      if (!isset($_SESSION['user_id'])) {
        Flight::redirect('/login', 303);
        return false;
      }

      $role = (string)($_SESSION['user_role'] ?? '');
      if (!in_array($role, $allowedRoles, true)) {
        Flight::halt(403, 'Accès refusé.', false);
        return false;
      }

      return true;
    };
  }

  public static function minimumRole($minimumRole) {
    return function () use ($minimumRole) {
      if (!isset($_SESSION['user_id'])) {
        Flight::redirect('/login', 303);
        return false;
      }

      $role = (string)($_SESSION['user_role'] ?? '');
      $roleLevel = self::ROLE_LEVELS[$role] ?? 0;
      $minimumLevel = self::ROLE_LEVELS[$minimumRole] ?? PHP_INT_MAX;

      if ($roleLevel < $minimumLevel) {
        Flight::halt(403, 'Accès refusé.', false);
        return false;
      }

      return true;
    };
  }
}
