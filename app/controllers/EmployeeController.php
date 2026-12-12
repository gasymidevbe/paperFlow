<?php
class EmployeeController {
  public static function index() {
    self::ensureCsrfToken();

    $sort = TableSort::fromRequest([
      'name' => 'u.name',
      'email' => 'u.email',
      'role' => 'r.name',
    ], 'name', 'asc', 'u.id');
    $perPage = 5;
    $pageButton = $_GET['page'] ?? 1;
    $page = filter_var($pageButton, FILTER_VALIDATE_INT);
    $page = $page !== false && $page >= 1 ? $page : 1;

    $pdo = Flight::db();
    $totalEmployees = (int)$pdo->query(
      'SELECT COUNT(*)
       FROM users u
       JOIN roles r ON r.id = u.role_id
       WHERE LOWER(r.name) IN (\'admin\', \'administrateur\', \'gestionnaire\', \'utilisateur\')
         AND u.deleted_at IS NULL'
    )->fetchColumn();
    $totalPages = max(1, (int)ceil($totalEmployees / $perPage));
    $page = min($page, $totalPages);

    $employees = Flight::db()->query(
      'SELECT u.id, u.name, u.email, r.name AS role
       FROM users u
       JOIN roles r ON r.id = u.role_id
       WHERE LOWER(r.name) IN (\'admin\', \'administrateur\', \'gestionnaire\', \'utilisateur\')
         AND u.deleted_at IS NULL
       ORDER BY ' . $sort['order_by'] . '
       LIMIT ' . $perPage . ' OFFSET ' . ($perPage * ($page - 1))
    )->fetchAll();

    Flight::render('auth/employees', [
      'employees' => $employees,
      'page' => $page,
      'totalPages' => $totalPages,
      'totalEmployees' => $totalEmployees,
      'success' => $_GET['success'] ?? '',
      'sort' => $sort,
    ]);
  }

  public static function details() {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
      http_response_code(400);
      self::renderDetails(null, [], 'Identifiant employé invalide.');
      return;
    }

    $statement = Flight::db()->prepare(
      'SELECT u.id, u.name, u.email, u.role_id, r.name AS role
       FROM users u
       JOIN roles r ON r.id = u.role_id
       WHERE u.id = :id
         AND LOWER(r.name) IN (\'admin\', \'administrateur\', \'gestionnaire\', \'utilisateur\')
         AND u.deleted_at IS NULL'
    );
    $statement->execute([':id' => $id]);
    $employee = $statement->fetch();
    if (!$employee) {
      http_response_code(404);
      self::renderDetails(null, [], 'Cet employé est introuvable.');
      return;
    }

    $roles = Flight::db()->query(
      'SELECT id, name FROM roles
       WHERE LOWER(name) NOT IN (\'visiteur\')
       ORDER BY id'
    )->fetchAll();

    self::renderDetails($employee, $roles, '', $_GET['success'] ?? '');
  }

  public static function updateRole() {
    $data = Flight::request()->data->getData();
    $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
      http_response_code(422);
      self::renderDetails(null, [], 'Identifiant employé invalide.');
      return;
    }

    if (!self::hasValidCsrfToken($data['csrf_token'] ?? null)) {
      http_response_code(400);
      self::renderEmployeeDetails((int)$id, 'Le formulaire a expiré. Rechargez la page et réessayez.');
      return;
    }

    $requestedRole = $data['role'] ?? null;
    if (!is_string($requestedRole)) {
      http_response_code(422);
      self::renderEmployeeDetails((int)$id, 'Sélectionnez un rôle valide.');
      return;
    }

    $pdo = Flight::db();
    $employeeQuery = $pdo->prepare(
      'SELECT u.id, u.role_id, r.name AS role
       FROM users u
       JOIN roles r ON r.id = u.role_id
       WHERE u.id = :id
         AND LOWER(r.name) IN (\'admin\', \'administrateur\', \'gestionnaire\', \'utilisateur\')
         AND u.deleted_at IS NULL'
    );
    $employeeQuery->execute([':id' => (int)$id]);
    $employee = $employeeQuery->fetch();
    if (!$employee) {
      http_response_code(404);
      self::renderDetails(null, [], 'Cet employé est introuvable.');
      return;
    }

    $roleQuery = $pdo->prepare('SELECT id, name FROM roles WHERE LOWER(name) = LOWER(?)');
    $roleQuery->execute([trim($requestedRole)]);
    $role = $roleQuery->fetch();
    if (!$role || strtolower($role['name']) === 'visiteur') {
      http_response_code(422);
      self::renderEmployeeDetails((int)$id, 'Sélectionnez un rôle valide.');
      return;
    }

    if ((int)$id === (int)($_SESSION['user_id'] ?? 0) && (int)$employee['role_id'] !== (int)$role['id']) {
      http_response_code(409);
      self::renderEmployeeDetails((int)$id, 'Vous ne pouvez pas modifier votre propre rôle.');
      return;
    }

    $isAdminRole = in_array(strtolower($employee['role']), ['admin', 'administrateur'], true);
    $willRemainAdmin = in_array(strtolower($role['name']), ['admin', 'administrateur'], true);
    if ($isAdminRole && !$willRemainAdmin) {
      $remainingAdmins = $pdo->query(
        'SELECT COUNT(*)
         FROM users u
         JOIN roles r ON r.id = u.role_id
         WHERE LOWER(r.name) IN (\'admin\', \'administrateur\')
           AND u.deleted_at IS NULL
           AND u.id <> ' . (int)$id
      )->fetchColumn();
      if ((int)$remainingAdmins === 0) {
        http_response_code(409);
        self::renderEmployeeDetails((int)$id, 'Le dernier administrateur doit conserver son rôle.');
        return;
      }
    }

    if (self::hasLegacyRoleColumn($pdo)) {
      $legacyRole = [
        'customer' => 'utilisateur',
        'admin' => 'administrateur',
        'gestionnaire' => 'gestionnaire',
      ][strtolower($role['name'])] ?? $role['name'];
      $update = $pdo->prepare(
        'UPDATE users
         SET role_id = :role_id, role = :legacy_role, updated_at = CURRENT_TIMESTAMP
         WHERE id = :id'
      );
      $update->execute([
        ':role_id' => (int)$role['id'],
        ':legacy_role' => $legacyRole,
        ':id' => (int)$id,
      ]);
    } else {
      $update = $pdo->prepare(
        'UPDATE users
         SET role_id = :role_id, updated_at = CURRENT_TIMESTAMP
         WHERE id = :id'
      );
      $update->execute([':role_id' => (int)$role['id'], ':id' => (int)$id]);
    }

    if (strtolower($role['name']) === 'customer') {
      Flight::redirect('/employees.html?success=updated', 303);
      return;
    }
    Flight::redirect('/employee-details.html?id=' . (int)$id . '&success=updated', 303);
  }

  private static function renderEmployeeDetails($id, $error) {
    if (!$id) {
      self::renderDetails(null, [], $error);
      return;
    }

    $statement = Flight::db()->prepare(
      'SELECT u.id, u.name, u.email, u.role_id, r.name AS role
       FROM users u
       JOIN roles r ON r.id = u.role_id
       WHERE u.id = :id AND u.deleted_at IS NULL'
    );
    $statement->execute([':id' => $id]);
    $employee = $statement->fetch();
    $roles = Flight::db()->query(
      'SELECT id, name FROM roles WHERE LOWER(name) <> \'visiteur\' ORDER BY id'
    )->fetchAll();
    self::renderDetails($employee ?: null, $roles, $error);
  }

  private static function renderDetails($employee, array $roles, $error, $success = '') {
    self::ensureCsrfToken();
    Flight::render('auth/employee-details', [
      'employee' => $employee,
      'roles' => $roles,
      'errors' => $error === '' ? [] : ['_global' => $error],
      'csrfToken' => $_SESSION['employees_csrf_token'],
      'success' => $success,
    ]);
  }

  private static function ensureCsrfToken() {
    if (!isset($_SESSION['employees_csrf_token'])) {
      $_SESSION['employees_csrf_token'] = bin2hex(random_bytes(32));
    }
  }

  private static function hasValidCsrfToken($token) {
    return is_string($token)
      && isset($_SESSION['employees_csrf_token'])
      && hash_equals($_SESSION['employees_csrf_token'], $token);
  }

  private static function hasLegacyRoleColumn(PDO $pdo) {
    if (DB_DRIVER !== 'sqlite') {
      return false;
    }
    foreach ($pdo->query('PRAGMA table_info(users)') as $column) {
      if ($column['name'] === 'role') {
        return true;
      }
    }
    return false;
  }
}
