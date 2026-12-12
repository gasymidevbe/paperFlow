<?php
class CustomerController {
  public static function index() {
    self::renderList();
  }

  public static function details() {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
      Flight::response()->status(400);
      Flight::render('auth/customers/customer-details', [
        'customer' => null,
        'error' => 'Identifiant client invalide.',
      ]);
      return;
    }

    $statement = Flight::db()->prepare(
      'SELECT id, last_name, first_name, phone, email, address, created_at, updated_at
       FROM customers
       WHERE id = :id' . self::activeCustomerClause()
    );
    $statement->execute([':id' => $id]);
    $customer = $statement->fetch();
    if (!$customer) {
      ErrorController::showNotFound('Ce client est introuvable.');
      return;
    }

    Flight::render('auth/customers/customer-details', [
      'customer' => $customer,
      'error' => '',
    ]);
  }

  public static function form() {
    self::renderForm();
  }

  public static function save() {
    $data = Flight::request()->data->getData();
    if (!self::hasValidCsrfToken($data['csrf_token'] ?? null)) {
      http_response_code(400);
      self::renderForm(['_global' => 'Le formulaire a expiré. Rechargez la page et réessayez.']);
      return;
    }

    $values = [
      'id' => trim((string)($data['id'] ?? '')),
      'last_name' => trim((string)($data['last_name'] ?? '')),
      'first_name' => trim((string)($data['first_name'] ?? '')),
      'phone' => trim((string)($data['phone'] ?? '')),
      'email' => trim((string)($data['email'] ?? '')),
      'address' => trim((string)($data['address'] ?? '')),
    ];
    $errors = [];

    if ($values['last_name'] === '') {
      $errors['last_name'] = 'Le nom est obligatoire.';
    }
    if ($values['email'] !== '' && filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
      $errors['email'] = 'Saisissez une adresse e-mail valide.';
    }
    foreach ([
      'last_name' => 100,
      'first_name' => 100,
      'phone' => 30,
      'email' => 150,
      'address' => 255,
    ] as $field => $maxLength) {
      if (strlen($values[$field]) > $maxLength) {
        $errors[$field] = 'Cette valeur dépasse la longueur autorisée.';
      }
    }
    if ($values['id'] !== '' && filter_var($values['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
      $errors['id'] = 'Identifiant client invalide.';
    }

    if ($errors !== []) {
      http_response_code(422);
      self::renderForm($errors, $values);
      return;
    }

    $pdo = Flight::db();
    if ($values['id'] === '') {
      $statement = $pdo->prepare(
        'INSERT INTO customers (last_name, first_name, phone, email, address)
         VALUES (:last_name, :first_name, :phone, :email, :address)'
      );
      $success = 'created';
    } else {
      $statement = $pdo->prepare(
        'UPDATE customers
         SET last_name = :last_name,
             first_name = :first_name,
             phone = :phone,
             email = :email,
             address = :address,
             updated_at = CURRENT_TIMESTAMP
         WHERE id = :id' . self::activeCustomerClause()
      );
      $statement->bindValue(':id', (int)$values['id'], PDO::PARAM_INT);
      $success = 'updated';
    }

    foreach (['last_name', 'first_name', 'phone', 'email', 'address'] as $field) {
      $statement->bindValue(':' . $field, $values[$field]);
    }
    $statement->execute();

    if ($values['id'] !== '' && $statement->rowCount() === 0) {
      $exists = $pdo->prepare('SELECT 1 FROM customers WHERE id = :id' . self::activeCustomerClause());
      $exists->execute([':id' => (int)$values['id']]);
      if (!$exists->fetchColumn()) {
        ErrorController::showNotFound('Ce client n’existe plus.');
        return;
      }
    }

    Flight::redirect('/customers.html?success=' . $success, 303);
  }

  public static function delete() {
    $data = Flight::request()->data->getData();
    if (!self::hasValidCsrfToken($data['csrf_token'] ?? null)) {
      http_response_code(400);
      self::renderList(['_global' => 'Le formulaire a expiré. Rechargez la page et réessayez.']);
      return;
    }

    $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
      http_response_code(422);
      self::renderList(['_global' => 'Identifiant client invalide.']);
      return;
    }

    $pdo = Flight::db();
    if (DB_DRIVER === 'mysql') {
      $statement = $pdo->prepare(
        'UPDATE customers
         SET deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
         WHERE id = :id' . self::activeCustomerClause()
      );
    } else {
      $statement = $pdo->prepare('DELETE FROM customers WHERE id = :id');
    }

    try {
      $statement->execute([':id' => $id]);
    } catch (PDOException $exception) {
      $isForeignKeyViolation = $exception->getCode() === '23000'
        || (int)($exception->errorInfo[1] ?? 0) === 19;
      if (!$isForeignKeyViolation) {
        throw $exception;
      }
      http_response_code(409);
      self::renderList(['_global' => 'Ce client a des commandes associées et ne peut pas être supprimé.']);
      return;
    }

    if ($statement->rowCount() === 0) {
      ErrorController::showNotFound('Ce client n’existe plus.');
      return;
    }

    Flight::redirect('/customers.html?success=deleted', 303);
  }

  private static function renderList(array $errors = []) {
    self::ensureCsrfToken();

    $sort = TableSort::fromRequest([
      'last_name' => 'last_name',
      'first_name' => 'first_name',
      'email' => 'email',
      'phone' => 'phone',
      'address' => 'address',
    ], 'last_name', 'asc', 'id');
    $perPage = 5;
    $pageButton = $_GET['page'] ?? 1;
    $page = filter_var($pageButton, FILTER_VALIDATE_INT);
    $page = $page !== false && $page >= 1 ? $page : 1;

    $pdo = Flight::db();
    $totalCustomers = (int)$pdo->query(
      'SELECT COUNT(*) FROM customers WHERE 1 = 1' . self::activeCustomerClause()
    )->fetchColumn();
    $totalPages = max(1, (int)ceil($totalCustomers / $perPage));
    $page = min($page, $totalPages);

    $customers = $pdo->query(
      'SELECT id, last_name, first_name, phone, email, address
       FROM customers
       WHERE 1 = 1' . self::activeCustomerClause() . '
       ORDER BY ' . $sort['order_by'] . '
       LIMIT ' . $perPage . ' OFFSET ' . ($perPage * ($page - 1))
    )->fetchAll();

    Flight::render('auth/customers/customer-list', [
      'customers' => $customers,
      'page' => $page,
      'totalPages' => $totalPages,
      'totalCustomers' => $totalCustomers,
      'errors' => $errors,
      'csrfToken' => $_SESSION['customers_csrf_token'],
      'success' => $_GET['success'] ?? '',
      'sort' => $sort,
    ]);
  }

  private static function renderForm(array $errors = [], array $values = []) {
    self::ensureCsrfToken();

    if ($values === [] && isset($_GET['edit'])) {
      $id = filter_var($_GET['edit'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
      if ($id === false) {
        http_response_code(400);
        $errors['_global'] = 'Identifiant client invalide.';
      } else {
        $statement = Flight::db()->prepare(
          'SELECT id, last_name, first_name, phone, email, address
           FROM customers
           WHERE id = :id' . self::activeCustomerClause()
        );
        $statement->execute([':id' => $id]);
        $values = $statement->fetch() ?: [];
        if ($values === []) {
          ErrorController::showNotFound('Ce client n’existe plus.');
          return;
        }
      }
    }

    Flight::render('auth/customers/customer-form', [
      'errors' => $errors,
      'values' => $values,
      'csrfToken' => $_SESSION['customers_csrf_token'],
    ]);
  }

  private static function ensureCsrfToken() {
    if (!isset($_SESSION['customers_csrf_token'])) {
      $_SESSION['customers_csrf_token'] = bin2hex(random_bytes(32));
    }
  }

  private static function hasValidCsrfToken($token) {
    return is_string($token)
      && isset($_SESSION['customers_csrf_token'])
      && hash_equals($_SESSION['customers_csrf_token'], $token);
  }

  private static function activeCustomerClause() {
    return DB_DRIVER === 'mysql' ? ' AND deleted_at IS NULL' : '';
  }
}
