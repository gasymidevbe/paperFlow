<?php
class OrderController {
  private const MAX_ITEMS = 50;
  private const MAX_TOTAL_CENTS = 9999999999;

  public static function index() {
    self::renderList();
  }

  public static function form() {
    self::renderForm();
  }

  public static function details() {
    $orderId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($orderId === false) {
      http_response_code(400);
      Flight::render('auth/order-details', [
        'order' => null,
        'items' => [],
        'error' => 'Identifiant de commande invalide.',
      ]);
      return;
    }

    $pdo = Flight::db();
    $statement = $pdo->prepare(
      'SELECT o.id, o.order_date, o.total_amount, o.status,
              c.first_name, c.last_name, c.phone, c.email, c.address,
              u.name AS employee_name
       FROM orders o
       JOIN customers c ON c.id = o.customer_id
       JOIN users u ON u.id = o.user_id
       WHERE o.id = :id' . self::activeOrderClause('o')
    );
    $statement->execute([':id' => $orderId]);
    $order = $statement->fetch();
    if (!$order) {
      http_response_code(404);
      Flight::render('auth/order-details', [
        'order' => null,
        'items' => [],
        'error' => 'Cette commande est introuvable.',
      ]);
      return;
    }

    $statement = $pdo->prepare(
      'SELECT ol.product_id, p.name AS product_name, ol.quantity, ol.unit_price, ol.subtotal
       FROM order_lines ol
       JOIN products p ON p.id = ol.product_id
       WHERE ol.order_id = :order_id' . self::activeOrderLineClause('ol') . '
       ORDER BY ol.id'
    );
    $statement->execute([':order_id' => $orderId]);

    Flight::render('auth/order-details', [
      'order' => $order,
      'items' => $statement->fetchAll(),
      'error' => '',
    ]);
  }

  public static function save() {
    $data = Flight::request()->data->getData();
    if (!self::hasValidCsrfToken($data['csrf_token'] ?? null)) {
      http_response_code(400);
      self::renderForm(['_global' => 'Le formulaire a expiré. Rechargez la page et réessayez.']);
      return;
    }

    $errors = [];
    $customerId = $data['customer_id'] ?? '';
    if (!is_string($customerId)) {
      $customerId = '';
      $errors['customer_id'] = 'Sélectionnez un client valide.';
    }

    $rawItems = $data['items'] ?? [];
    $items = [];
    if (!is_array($rawItems) || $rawItems === []) {
      $errors['items'] = 'Ajoutez au moins un produit à la commande.';
    } elseif (count($rawItems) > self::MAX_ITEMS) {
      $errors['items'] = 'Une commande ne peut pas contenir plus de ' . self::MAX_ITEMS . ' lignes.';
    } else {
      foreach ($rawItems as $index => $item) {
        if (!is_array($item)) {
          $errors['item_' . $index] = 'Ligne de commande invalide.';
          $items[] = ['product_id' => '', 'quantity' => '1'];
          continue;
        }

        $productId = $item['product_id'] ?? '';
        $quantity = $item['quantity'] ?? '';
        if (!is_string($productId) || !is_string($quantity)) {
          $errors['item_' . $index] = 'Sélectionnez un produit et une quantité valides.';
          $items[] = ['product_id' => '', 'quantity' => '1'];
          continue;
        }

        $items[] = [
          'product_id' => trim($productId),
          'quantity' => trim($quantity),
        ];
      }
    }

    $customerId = trim($customerId);
    $validatedCustomerId = filter_var($customerId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($validatedCustomerId === false) {
      $errors['customer_id'] = 'Sélectionnez un client valide.';
    }

    $productIds = [];
    $quantities = [];
    foreach ($items as $index => $item) {
      $productId = filter_var($item['product_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
      $quantity = filter_var($item['quantity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
      if ($productId === false || $quantity === false) {
        $errors['item_' . $index] = 'Choisissez un produit et indiquez une quantité entière supérieure à zéro.';
        continue;
      }

      $items[$index]['product_id'] = (string)$productId;
      $items[$index]['quantity'] = (string)$quantity;
      $productIds[] = (int)$productId;
      $quantities[$index] = (int)$quantity;
    }

    if ($errors !== []) {
      http_response_code(422);
      self::renderForm($errors, ['customer_id' => $customerId, 'items' => $items]);
      return;
    }

    $productIds = array_values(array_unique($productIds));
    $pdo = Flight::db();
    $pdo->beginTransaction();

    try {
      $customer = $pdo->prepare(
        'SELECT 1 FROM customers WHERE id = :id' . self::activeCustomerClause()
      );
      $customer->execute([':id' => (int)$validatedCustomerId]);
      if (!$customer->fetchColumn()) {
        $pdo->rollBack();
        http_response_code(422);
        self::renderForm(
          ['customer_id' => 'Le client sélectionné n’existe plus.'],
          ['customer_id' => $customerId, 'items' => $items]
        );
        return;
      }

      $placeholders = [];
      $parameters = [];
      foreach ($productIds as $index => $productId) {
        $placeholder = ':product_' . $index;
        $placeholders[] = $placeholder;
        $parameters[$placeholder] = $productId;
      }
      $productQuery = $pdo->prepare(
        'SELECT id, name, price, stock_quantity
         FROM products
         WHERE id IN (' . implode(', ', $placeholders) . ')' . self::activeProductClause()
      );
      $productQuery->execute($parameters);
      $products = [];
      foreach ($productQuery->fetchAll() as $product) {
        $products[(int)$product['id']] = $product;
      }

      $requestedByProduct = [];
      foreach ($items as $index => $item) {
        $productId = (int)$item['product_id'];
        $quantity = $quantities[$index];
        if (!isset($products[$productId])) {
          $errors['item_' . $index] = 'Le produit sélectionné n’est plus disponible.';
          continue;
        }
        $requestedByProduct[$productId] = ($requestedByProduct[$productId] ?? 0) + $quantity;
      }

      foreach ($requestedByProduct as $productId => $quantity) {
        if ($quantity > (int)$products[$productId]['stock_quantity']) {
          foreach ($items as $index => $item) {
            if ((int)$item['product_id'] === $productId) {
              $errors['item_' . $index] = 'Stock insuffisant pour « ' . $products[$productId]['name'] . ' ».';
            }
          }
        }
      }

      $totalCents = 0;
      if ($errors === []) {
        foreach ($items as $index => $item) {
          $product = $products[(int)$item['product_id']];
          $unitPriceCents = self::toCents($product['price']);
          $quantity = $quantities[$index];
          if ($unitPriceCents > 0 && $quantity > intdiv(self::MAX_TOTAL_CENTS - $totalCents, $unitPriceCents)) {
            $errors['_global'] = 'Le montant total de la commande dépasse la limite autorisée.';
            break;
          }
          $totalCents += $unitPriceCents * $quantity;
        }
      }

      if ($errors !== []) {
        $pdo->rollBack();
        http_response_code(422);
        self::renderForm($errors, ['customer_id' => $customerId, 'items' => $items]);
        return;
      }

      $order = $pdo->prepare(
        'INSERT INTO orders (customer_id, user_id, total_amount, status)
         VALUES (:customer_id, :user_id, :total_amount, :status)'
      );
      $order->execute([
        ':customer_id' => (int)$validatedCustomerId,
        ':user_id' => (int)$_SESSION['user_id'],
        ':total_amount' => self::fromCents($totalCents),
        ':status' => 'validée',
      ]);
      $orderId = (int)$pdo->lastInsertId();

      $stockUpdate = $pdo->prepare(
        'UPDATE products
         SET stock_quantity = stock_quantity - :quantity_to_subtract,
             updated_at = CURRENT_TIMESTAMP
         WHERE id = :id
           AND stock_quantity >= :minimum_quantity' . self::activeProductClause()
      );
      foreach ($requestedByProduct as $productId => $quantity) {
        $stockUpdate->execute([
          ':quantity_to_subtract' => $quantity,
          ':minimum_quantity' => $quantity,
          ':id' => $productId,
        ]);
        if ($stockUpdate->rowCount() !== 1) {
          $pdo->rollBack();
          http_response_code(409);
          self::renderForm(
            ['_global' => 'Le stock a changé pendant la création. Vérifiez les quantités et réessayez.'],
            ['customer_id' => $customerId, 'items' => $items]
          );
          return;
        }
      }

      $line = $pdo->prepare(
        'INSERT INTO order_lines (order_id, product_id, quantity, unit_price, subtotal)
         VALUES (:order_id, :product_id, :quantity, :unit_price, :subtotal)'
      );
      foreach ($items as $index => $item) {
        $product = $products[(int)$item['product_id']];
        $quantity = $quantities[$index];
        $unitPriceCents = self::toCents($product['price']);
        $line->execute([
          ':order_id' => $orderId,
          ':product_id' => (int)$item['product_id'],
          ':quantity' => $quantity,
          ':unit_price' => $product['price'],
          ':subtotal' => self::fromCents($unitPriceCents * $quantity),
        ]);
      }

      $pdo->commit();
    } catch (Throwable $exception) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      throw $exception;
    }

    Flight::redirect('/orders.html?success=created', 303);
  }

  private static function renderList(array $errors = []) {
    self::ensureCsrfToken();

    $pdo = Flight::db();
    $statuses = $pdo->query(
      'SELECT DISTINCT status FROM orders WHERE 1 = 1' . self::activeOrderClause() . ' ORDER BY status'
    )->fetchAll(PDO::FETCH_COLUMN);
    $filters = [
      'status' => is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '',
      'date_from' => is_string($_GET['date_from'] ?? null) ? trim($_GET['date_from']) : '',
      'date_to' => is_string($_GET['date_to'] ?? null) ? trim($_GET['date_to']) : '',
    ];

    if ($filters['status'] !== '' && !in_array($filters['status'], $statuses, true)) {
      $filters['status'] = '';
      $errors['_global'] = 'Le statut sélectionné est invalide.';
      http_response_code(422);
    }
    foreach (['date_from', 'date_to'] as $dateField) {
      if ($filters[$dateField] !== '' && !self::isValidDate($filters[$dateField])) {
        $filters[$dateField] = '';
        $errors['_global'] = 'Saisissez des dates valides.';
        http_response_code(422);
      }
    }
    if ($filters['date_from'] !== '' && $filters['date_to'] !== ''
      && $filters['date_from'] > $filters['date_to']) {
      $filters['date_from'] = '';
      $filters['date_to'] = '';
      $errors['_global'] = 'La date de début doit précéder ou être égale à la date de fin.';
      http_response_code(422);
    }

    $sort = TableSort::fromRequest([
      'id' => 'o.id',
      'customer' => 'c.last_name',
      'date' => 'o.order_date',
      'lines' => 'COUNT(ol.id)',
      'total' => 'o.total_amount',
      'status' => 'o.status',
    ], 'date', 'desc', 'o.id');
    $where = ['1 = 1' . self::activeOrderClause('o')];
    $parameters = [];
    if ($filters['status'] !== '') {
      $where[] = 'o.status = :status';
      $parameters[':status'] = $filters['status'];
    }
    if ($filters['date_from'] !== '') {
      $where[] = 'DATE(o.order_date) >= :date_from';
      $parameters[':date_from'] = $filters['date_from'];
    }
    if ($filters['date_to'] !== '') {
      $where[] = 'DATE(o.order_date) <= :date_to';
      $parameters[':date_to'] = $filters['date_to'];
    }
    $statement = $pdo->prepare(
      'SELECT o.id, o.order_date, o.total_amount, o.status,
              c.first_name, c.last_name, COUNT(ol.id) AS line_count
       FROM orders o
       JOIN customers c ON c.id = o.customer_id' . self::activeCustomerClause('c') . '
       LEFT JOIN order_lines ol ON ol.order_id = o.id' . self::activeOrderLineClause('ol') . '
       WHERE ' . implode(' AND ', $where) . '
       GROUP BY o.id, o.order_date, o.total_amount, o.status, c.first_name, c.last_name
       ORDER BY ' . $sort['order_by']
    );
    $statement->execute($parameters);
    $orders = $statement->fetchAll();

    Flight::render('auth/order-list', [
      'orders' => $orders,
      'errors' => $errors,
      'csrfToken' => $_SESSION['orders_csrf_token'],
      'success' => $_GET['success'] ?? '',
      'sort' => $sort,
      'statuses' => $statuses,
      'filters' => $filters,
    ]);
  }

  private static function renderForm(array $errors = [], array $values = []) {
    self::ensureCsrfToken();
    $pdo = Flight::db();

    $customers = $pdo->query(
      'SELECT id, first_name, last_name
       FROM customers
       WHERE 1 = 1' . self::activeCustomerClause() . '
       ORDER BY last_name, first_name'
    )->fetchAll();
    $products = $pdo->query(
      'SELECT id, name, reference, price, stock_quantity
       FROM products
       WHERE stock_quantity > 0' . self::activeProductClause() . '
       ORDER BY name'
    )->fetchAll();

    if (!isset($values['items']) || $values['items'] === []) {
      $values['items'] = [['product_id' => '', 'quantity' => '1']];
    }

    Flight::render('auth/order-form', [
      'customers' => $customers,
      'products' => $products,
      'errors' => $errors,
      'values' => $values,
      'csrfToken' => $_SESSION['orders_csrf_token'],
    ]);
  }

  private static function ensureCsrfToken() {
    if (!isset($_SESSION['orders_csrf_token'])) {
      $_SESSION['orders_csrf_token'] = bin2hex(random_bytes(32));
    }
  }

  private static function hasValidCsrfToken($token) {
    return is_string($token)
      && isset($_SESSION['orders_csrf_token'])
      && hash_equals($_SESSION['orders_csrf_token'], $token);
  }

  private static function toCents($amount) {
    [$whole, $fraction] = array_pad(explode('.', (string)$amount, 2), 2, '0');
    return ((int)$whole * 100) + (int)str_pad(substr($fraction, 0, 2), 2, '0');
  }

  private static function fromCents($amount) {
    return intdiv($amount, 100) . '.' . str_pad((string)($amount % 100), 2, '0', STR_PAD_LEFT);
  }

  private static function isValidDate($value) {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false
      && $date->format('Y-m-d') === $value
      && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
  }

  private static function activeOrderClause($alias = '') {
    return DB_DRIVER === 'mysql'
      ? ' AND ' . ($alias === '' ? '' : $alias . '.') . 'deleted_at IS NULL'
      : '';
  }

  private static function activeCustomerClause($alias = '') {
    return DB_DRIVER === 'mysql'
      ? ' AND ' . ($alias === '' ? '' : $alias . '.') . 'deleted_at IS NULL'
      : '';
  }

  private static function activeProductClause($alias = '') {
    return DB_DRIVER === 'mysql'
      ? ' AND ' . ($alias === '' ? '' : $alias . '.') . 'deleted_at IS NULL'
      : '';
  }

  private static function activeOrderLineClause($alias = '') {
    return DB_DRIVER === 'mysql'
      ? ' AND ' . ($alias === '' ? '' : $alias . '.') . 'deleted_at IS NULL'
      : '';
  }
}
