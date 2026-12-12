<?php
class ProductController {
  public static function index() {
    self::renderList();
  }

  public static function details() {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
      Flight::response()->status(400);
      Flight::render('auth/products/product-details', [
        'product' => null,
        'error' => 'Identifiant produit invalide.',
      ]);
      return;
    }

    $statement = Flight::db()->prepare(
      'SELECT p.id, p.name, p.description, p.reference, p.price, p.stock_quantity,
              p.created_at, p.updated_at, c.name AS category_name
       FROM products p
       JOIN categories c ON c.id = p.category_id' . self::activeProductClause('p') . self::activeCategoryClause('c') . '
       WHERE p.id = :id'
    );
    $statement->execute([':id' => $id]);
    $product = $statement->fetch();
    if (!$product) {
      ErrorController::showNotFound('Ce produit est introuvable.');
      return;
    }

    Flight::render('auth/products/product-details', [
      'product' => $product,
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

    $values = [];
    $errors = [];
    foreach (['id', 'category_id', 'name', 'description', 'reference', 'price', 'stock_quantity'] as $field) {
      $value = $data[$field] ?? '';
      if (!is_string($value)) {
        $errors[$field] = 'Valeur invalide.';
        $value = '';
      }
      $values[$field] = trim($value);
    }

    if ($values['name'] === '') {
      $errors['name'] = 'Le nom du produit est obligatoire.';
    } elseif (strlen($values['name']) > 150) {
      $errors['name'] = 'Le nom ne peut pas dépasser 150 caractères.';
    }

    $categoryId = filter_var($values['category_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($categoryId === false || !self::categoryExists((int)$categoryId)) {
      $errors['category_id'] = 'Sélectionnez une catégorie valide.';
    }

    $price = str_replace(',', '.', $values['price']);
    if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $price) || (float)$price > 99999999.99) {
      $errors['price'] = 'Saisissez un prix positif avec au plus deux décimales.';
    } else {
      $values['price'] = number_format((float)$price, 2, '.', '');
    }

    if ($values['stock_quantity'] === '' || !ctype_digit($values['stock_quantity']) || (float)$values['stock_quantity'] > 4294967295) {
      $errors['stock_quantity'] = 'Le stock doit être un nombre entier positif ou nul.';
    }
    if (strlen($values['reference']) > 50) {
      $errors['reference'] = 'La référence ne peut pas dépasser 50 caractères.';
    }
    if (strlen($values['description']) > 5000) {
      $errors['description'] = 'La description ne peut pas dépasser 5 000 caractères.';
    }
    if ($values['id'] !== '' && filter_var($values['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
      $errors['id'] = 'Identifiant produit invalide.';
    }

    if ($errors !== []) {
      http_response_code(422);
      self::renderForm($errors, $values);
      return;
    }

    $pdo = Flight::db();
    if ($values['id'] === '') {
      $statement = $pdo->prepare(
        'INSERT INTO products (category_id, name, description, reference, price, stock_quantity)
         VALUES (:category_id, :name, :description, :reference, :price, :stock_quantity)'
      );
      $success = 'created';
    } else {
      $statement = $pdo->prepare(
        'UPDATE products
         SET category_id = :category_id,
             name = :name,
             description = :description,
             reference = :reference,
             price = :price,
             stock_quantity = :stock_quantity,
             updated_at = CURRENT_TIMESTAMP
         WHERE id = :id' . self::activeProductClause()
      );
      $statement->bindValue(':id', (int)$values['id'], PDO::PARAM_INT);
      $success = 'updated';
    }

    $statement->bindValue(':category_id', (int)$values['category_id'], PDO::PARAM_INT);
    $statement->bindValue(':name', $values['name']);
    $statement->bindValue(':description', $values['description']);
    if ($values['reference'] === '') {
      $statement->bindValue(':reference', null, PDO::PARAM_NULL);
    } else {
      $statement->bindValue(':reference', $values['reference']);
    }
    $statement->bindValue(':price', $values['price']);
    $statement->bindValue(':stock_quantity', (int)$values['stock_quantity'], PDO::PARAM_INT);

    try {
      $statement->execute();
    } catch (PDOException $exception) {
      $message = strtolower($exception->getMessage());
      $isReferenceConflict = $exception->getCode() === '23000'
        && str_contains($message, 'reference')
        && (str_contains($message, 'duplicate') || str_contains($message, 'unique'));
      if (!$isReferenceConflict) {
        throw $exception;
      }
      http_response_code(409);
      self::renderForm(['reference' => 'Cette référence est déjà utilisée.'], $values);
      return;
    }

    if ($values['id'] !== '' && $statement->rowCount() === 0) {
      $exists = $pdo->prepare('SELECT 1 FROM products WHERE id = :id' . self::activeProductClause());
      $exists->execute([':id' => (int)$values['id']]);
      if (!$exists->fetchColumn()) {
        ErrorController::showNotFound('Ce produit n’existe plus.');
        return;
      }
    }

    Flight::redirect('/products.html?success=' . $success, 303);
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
      self::renderList(['_global' => 'Identifiant produit invalide.']);
      return;
    }

    $pdo = Flight::db();
    if (DB_DRIVER === 'mysql') {
      $statement = $pdo->prepare(
        'UPDATE products
         SET deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
         WHERE id = :id' . self::activeProductClause()
      );
    } else {
      $statement = $pdo->prepare('DELETE FROM products WHERE id = :id');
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
      self::renderList(['_global' => 'Ce produit est utilisé dans une commande et ne peut pas être supprimé.']);
      return;
    }

    if ($statement->rowCount() === 0) {
      ErrorController::showNotFound('Ce produit n’existe plus.');
      return;
    }

    Flight::redirect('/products.html?success=deleted', 303);
  }

  private static function renderList(array $errors = []) {
    self::ensureCsrfToken();

    $pdo = Flight::db();
    $categories = $pdo->query(
      'SELECT id, name FROM categories WHERE 1 = 1' . self::activeCategoryClause() . ' ORDER BY name'
    )->fetchAll();
    $categoryFilter = is_string($_GET['category'] ?? null) ? trim($_GET['category']) : '';
    $categoryIds = array_column($categories, 'id');
    if ($categoryFilter !== '' && (
      filter_var($categoryFilter, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
      || !in_array((int)$categoryFilter, array_map('intval', $categoryIds), true)
    )) {
      $categoryFilter = '';
      $errors['_global'] = 'La catégorie sélectionnée est invalide.';
      http_response_code(422);
    } elseif ($categoryFilter !== '') {
      $categoryFilter = (string)(int)$categoryFilter;
    }

    $sort = TableSort::fromRequest([
      'name' => 'p.name',
      'reference' => 'p.reference',
      'category' => 'c.name',
      'price' => 'p.price',
      'stock' => 'p.stock_quantity',
    ], 'name', 'asc', 'p.id');
    $perPage = 5;
    $pageButton = $_GET['page'] ?? 1;
    $page = filter_var($pageButton, FILTER_VALIDATE_INT);
    $page = $page !== false && $page >= 1 ? $page : 1;

    $sql = 'SELECT p.id, p.name, p.description, p.reference, p.price, p.stock_quantity, c.name AS category_name
       FROM products p
       JOIN categories c ON c.id = p.category_id' . self::activeProductClause('p') . self::activeCategoryClause('c') . '
       WHERE 1 = 1';
    $countSql = 'SELECT COUNT(*)
       FROM products p
       JOIN categories c ON c.id = p.category_id' . self::activeProductClause('p') . self::activeCategoryClause('c') . '
       WHERE 1 = 1';
    $parameters = [];
    if ($categoryFilter !== '') {
      $sql .= ' AND p.category_id = :category_id';
      $countSql .= ' AND p.category_id = :category_id';
      $parameters[':category_id'] = (int)$categoryFilter;
    }
    $totalStatement = $pdo->prepare($countSql);
    $totalStatement->execute($parameters);
    $totalProducts = (int)$totalStatement->fetchColumn();
    $totalPages = max(1, (int)ceil($totalProducts / $perPage));
    $page = min($page, $totalPages);

    $sql .= ' ORDER BY ' . $sort['order_by']
      . ' LIMIT ' . $perPage . ' OFFSET ' . ($perPage * ($page - 1));
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    $products = $statement->fetchAll();

    Flight::render('auth/products/product-list', [
      'products' => $products,
      'page' => $page,
      'totalPages' => $totalPages,
      'totalProducts' => $totalProducts,
      'categories' => $categories,
      'categoryFilter' => $categoryFilter,
      'errors' => $errors,
      'csrfToken' => $_SESSION['products_csrf_token'],
      'success' => $_GET['success'] ?? '',
      'sort' => $sort,
    ]);
  }

  private static function renderForm(array $errors = [], array $values = []) {
    self::ensureCsrfToken();

    $categories = Flight::db()->query(
      'SELECT id, name FROM categories WHERE 1 = 1' . self::activeCategoryClause() . ' ORDER BY name'
    )->fetchAll();

    if ($values === [] && isset($_GET['edit'])) {
      $id = filter_var($_GET['edit'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
      if ($id === false) {
        http_response_code(400);
        $errors['_global'] = 'Identifiant produit invalide.';
      } else {
        $statement = Flight::db()->prepare(
          'SELECT id, category_id, name, description, reference, price, stock_quantity
           FROM products WHERE id = :id' . self::activeProductClause()
        );
        $statement->execute([':id' => $id]);
        $values = $statement->fetch() ?: [];
        if ($values === []) {
          ErrorController::showNotFound('Ce produit n’existe plus.');
          return;
        }
      }
    }

    Flight::render('auth/products/product-form', [
      'categories' => $categories,
      'errors' => $errors,
      'values' => $values,
      'csrfToken' => $_SESSION['products_csrf_token'],
    ]);
  }

  private static function categoryExists($id) {
    $statement = Flight::db()->prepare(
      'SELECT 1 FROM categories WHERE id = :id' . self::activeCategoryClause()
    );
    $statement->execute([':id' => $id]);
    return (bool)$statement->fetchColumn();
  }

  private static function ensureCsrfToken() {
    if (!isset($_SESSION['products_csrf_token'])) {
      $_SESSION['products_csrf_token'] = bin2hex(random_bytes(32));
    }
  }

  private static function hasValidCsrfToken($token) {
    return is_string($token)
      && isset($_SESSION['products_csrf_token'])
      && hash_equals($_SESSION['products_csrf_token'], $token);
  }

  private static function activeProductClause($alias = '') {
    return DB_DRIVER === 'mysql'
      ? ' AND ' . ($alias === '' ? '' : $alias . '.') . 'deleted_at IS NULL'
      : '';
  }

  private static function activeCategoryClause($alias = '') {
    return DB_DRIVER === 'mysql'
      ? ' AND ' . ($alias === '' ? '' : $alias . '.') . 'deleted_at IS NULL'
      : '';
  }
}
