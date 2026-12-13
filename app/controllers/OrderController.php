<?php
class OrderController {
  private const MAX_ITEMS = 50;
  private const MAX_TOTAL_CENTS = 9999999999;

  public static function index() {
    self::renderList();
  }

  public static function getTodaysOrders() {
    return self::fetchOrders(date('Y-m-d'));
  }

  public static function getPendingOrders() {
    return self::fetchOrders(null, 'pending');
  }

  public static function getDashboardSales($periodDays) {
    $periodDays = (int)$periodDays;
    $endDate = date('Y-m-d');
    $startDate = date('Y-m-d', strtotime('-' . ($periodDays - 1) . ' days'));
    $pdo = Flight::db();

    $revenueQuery = $pdo->prepare(
      'SELECT DATE(o.order_date) AS day, SUM(o.total_amount) AS revenue
       FROM orders o
       JOIN order_statuses os ON os.id = o.status_id
       JOIN customers c ON c.id = o.customer_id' . self::activeCustomerClause('c') . '
       WHERE os.name = :status
         AND DATE(o.order_date) BETWEEN :start_date AND :end_date' . self::activeOrderClause('o') . '
       GROUP BY DATE(o.order_date)
       ORDER BY DATE(o.order_date)'
    );
    $revenueQuery->execute([
      ':status' => 'validated',
      ':start_date' => $startDate,
      ':end_date' => $endDate,
    ]);

    $revenueByDate = [];
    foreach ($revenueQuery->fetchAll() as $row) {
      $revenueByDate[$row['day']] = (float)$row['revenue'];
    }

    $revenueByDay = [];
    for ($offset = 0; $offset < $periodDays; $offset++) {
      $date = date('Y-m-d', strtotime($startDate . ' +' . $offset . ' days'));
      $revenueByDay[] = [
        'date' => $date,
        'label' => date('d/m', strtotime($date)),
        'revenue' => $revenueByDate[$date] ?? 0,
      ];
    }

    $topProductsQuery = $pdo->prepare(
      'SELECT p.name, SUM(ol.quantity) AS quantity_sold
       FROM order_lines ol
       JOIN orders o ON o.id = ol.order_id' . self::activeOrderClause('o') . '
       JOIN order_statuses os ON os.id = o.status_id
       JOIN customers c ON c.id = o.customer_id' . self::activeCustomerClause('c') . '
       JOIN products p ON p.id = ol.product_id' . self::activeProductClause('p') . '
       WHERE os.name = :status
         AND DATE(o.order_date) BETWEEN :start_date AND :end_date' . self::activeOrderLineClause('ol') . '
       GROUP BY p.id, p.name
       ORDER BY quantity_sold DESC, p.name ASC
       LIMIT 5'
    );
    $topProductsQuery->execute([
      ':status' => 'validated',
      ':start_date' => $startDate,
      ':end_date' => $endDate,
    ]);

    return [
      'startDate' => $startDate,
      'endDate' => $endDate,
      'revenueByDay' => $revenueByDay,
      'totalRevenue' => array_sum(array_column($revenueByDay, 'revenue')),
      'topProducts' => $topProductsQuery->fetchAll(),
    ];
  }

  private static function fetchOrders($date = null, $status = null) {
    $where = ['1 = 1' . self::activeOrderClause('o')];
    $parameters = [];
    if ($date !== null) {
      $where[] = 'DATE(o.order_date) = :today';
      $parameters[':today'] = $date;
    }
    if ($status !== null) {
      $where[] = 'os.name = :status';
      $parameters[':status'] = $status;
    }

    $statement = Flight::db()->prepare(
      'SELECT o.id, o.order_date, o.total_amount, os.label AS status,
              c.first_name, c.last_name, COUNT(ol.id) AS line_count
       FROM orders o
       JOIN order_statuses os ON os.id = o.status_id
       JOIN customers c ON c.id = o.customer_id' . self::activeCustomerClause('c') . '
       LEFT JOIN order_lines ol ON ol.order_id = o.id' . self::activeOrderLineClause('ol') . '
       WHERE ' . implode(' AND ', $where) . '
       GROUP BY o.id, o.order_date, o.total_amount, os.label, c.first_name, c.last_name
       ORDER BY o.order_date DESC, o.id DESC'
    );
    $statement->execute($parameters);

    return $statement->fetchAll();
  }

  public static function form() {
    if (isset($_GET['edit']) && !self::canManageOrders()) {
      Flight::halt(403, 'Accès refusé.', false);
      return;
    }

    self::renderForm();
  }

  public static function details() {
    $orderId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($orderId === false) {
      Flight::response()->status(400);
      Flight::render('auth/orders/order-details', [
        'order' => null,
        'items' => [],
        'statusHistory' => [],
        'error' => 'Identifiant de commande invalide.',
      ]);
      return;
    }

    $pdo = Flight::db();
    $statement = $pdo->prepare(
      'SELECT o.id, o.order_date, o.total_amount, os.label AS status,
              c.first_name, c.last_name, c.phone, c.email, c.address,
              u.name AS employee_name
       FROM orders o
       JOIN order_statuses os ON os.id = o.status_id
       JOIN customers c ON c.id = o.customer_id
       JOIN users u ON u.id = o.user_id
       WHERE o.id = :id' . self::activeOrderClause('o')
    );
    $statement->execute([':id' => $orderId]);
    $order = $statement->fetch();
    if (!$order) {
      ErrorController::showNotFound('Cette commande est introuvable.');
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
    $history = $pdo->prepare(
      'SELECT old_status.label AS old_status,
              new_status.label AS new_status,
              users.name AS changed_by,
              history.changed_at
       FROM order_status_history history
       JOIN order_statuses old_status ON old_status.id = history.old_status_id
       JOIN order_statuses new_status ON new_status.id = history.new_status_id
       JOIN users ON users.id = history.user_id
       WHERE history.order_id = :order_id
       ORDER BY history.changed_at ASC, history.id ASC'
    );
    $history->execute([':order_id' => $orderId]);

    Flight::render('auth/orders/order-details', [
      'order' => $order,
      'items' => $statement->fetchAll(),
      'statusHistory' => $history->fetchAll(),
      'error' => '',
    ]);
  }

  public static function save() {
    $data = Flight::request()->data->getData();
    if (!empty($data['id']) && !self::canManageOrders()) {
      Flight::halt(403, 'Accès refusé.', false);
      return;
    }

    if (!self::hasValidCsrfToken($data['csrf_token'] ?? null)) {
      Flight::response()->status(400);
      self::renderForm(['_global' => 'Le formulaire a expiré. Rechargez la page et réessayez.']);
      return;
    }

    $errors = [];
    $rawOrderId = $data['id'] ?? '';
    if (!is_string($rawOrderId)) {
      $rawOrderId = '';
      $errors['id'] = 'Identifiant de commande invalide.';
    }
    $rawOrderId = trim($rawOrderId);
    $orderId = null;
    if ($rawOrderId !== '') {
      $validatedOrderId = filter_var($rawOrderId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
      if ($validatedOrderId === false) {
        $errors['id'] = 'Identifiant de commande invalide.';
      } else {
        $orderId = (int)$validatedOrderId;
      }
    }

    $rawStatusId = $data['status_id'] ?? '';
    $statusId = null;
    if ($orderId !== null) {
      if (!is_string($rawStatusId)) {
        $rawStatusId = '';
        $errors['status_id'] = 'Sélectionnez un statut valide.';
      }
      $rawStatusId = trim($rawStatusId);
      $validatedStatusId = filter_var($rawStatusId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
      if ($validatedStatusId === false) {
        $errors['status_id'] = 'Sélectionnez un statut valide.';
      } else {
        $statusId = (int)$validatedStatusId;
      }
    } else {
      $rawStatusId = '';
    }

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

    $formValues = [
      'id' => $rawOrderId,
      'customer_id' => $customerId,
      'items' => $items,
      'status_id' => $rawStatusId,
    ];
    if ($errors !== []) {
      Flight::response()->status(422);
      self::renderForm($errors, $formValues);
      return;
    }

    $productIds = array_values(array_unique($productIds));
    $pdo = Flight::db();
    if ($orderId === null) {
      $pendingStatusId = self::getOrderStatusId($pdo, 'pending');
      $selectedStatusName = 'pending';
    } else {
      $validStatus = $pdo->prepare('SELECT name FROM order_statuses WHERE id = :id');
      $validStatus->execute([':id' => $statusId]);
      $selectedStatusName = $validStatus->fetchColumn();
      if ($selectedStatusName === false) {
        Flight::response()->status(422);
        self::renderForm(['status_id' => 'Sélectionnez un statut valide.'], $formValues);
        return;
      }
    }
    $pdo->beginTransaction();

    try {
      $oldQuantities = [];
      $oldReservedQuantities = [];
      if ($orderId !== null) {
        $existingOrder = $pdo->prepare(
          'SELECT o.id, o.status_id, os.name AS status_name
           FROM orders o
           JOIN order_statuses os ON os.id = o.status_id
           WHERE o.id = :id' . self::activeOrderClause('o')
        );
        $existingOrder->execute([':id' => $orderId]);
        $existingOrderData = $existingOrder->fetch();
        if (!$existingOrderData) {
          $pdo->rollBack();
          ErrorController::showNotFound('Cette commande n’existe plus.');
          return;
        }

        $previousStatusId = (int)$existingOrderData['status_id'];
        if ($previousStatusId !== $statusId) {
          if (!self::canManageOrders()) {
            $pdo->rollBack();
            $formValues['status_id'] = (string)$previousStatusId;
            Flight::response()->status(403);
            self::renderForm(['status_id' => 'Seul un gestionnaire ou un administrateur peut changer le statut.'], $formValues);
            return;
          }
          if (!OrderStatusTransition::allows($existingOrderData['status_name'], $selectedStatusName)) {
            $pdo->rollBack();
            $formValues['status_id'] = (string)$previousStatusId;
            Flight::response()->status(422);
            self::renderForm(['status_id' => 'Cette transition de statut n’est pas autorisée.'], $formValues);
            return;
          }
        }

        $existingLines = $pdo->prepare(
          'SELECT product_id, SUM(quantity) AS quantity
           FROM order_lines
           WHERE order_id = :order_id' . self::activeOrderLineClause() . '
           GROUP BY product_id'
        );
        $existingLines->execute([':order_id' => $orderId]);
        foreach ($existingLines->fetchAll() as $line) {
          $oldQuantities[(int)$line['product_id']] = (int)$line['quantity'];
        }
        if ($existingOrderData['status_name'] !== 'cancelled') {
          $oldReservedQuantities = $oldQuantities;
        }
        $productIds = array_values(array_unique(array_merge($productIds, array_keys($oldQuantities))));
      }

      $customer = $pdo->prepare(
        'SELECT 1 FROM customers WHERE id = :id' . self::activeCustomerClause()
      );
      $customer->execute([':id' => (int)$validatedCustomerId]);
      if (!$customer->fetchColumn()) {
        $pdo->rollBack();
        Flight::response()->status(422);
        self::renderForm(['customer_id' => 'Le client sélectionné n’existe plus.'], $formValues);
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
        'SELECT id, name, price, stock_quantity, deleted_at
         FROM products
         WHERE id IN (' . implode(', ', $placeholders) . ')'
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
        if (!isset($products[$productId]) || $products[$productId]['deleted_at'] !== null) {
          $errors['item_' . $index] = 'Le produit sélectionné n’est plus disponible.';
          continue;
        }
        $requestedByProduct[$productId] = ($requestedByProduct[$productId] ?? 0) + $quantity;
      }

      foreach ($requestedByProduct as $productId => $quantity) {
        $availableStock = (int)$products[$productId]['stock_quantity'] + ($oldReservedQuantities[$productId] ?? 0);
        if ($quantity > $availableStock) {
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
        Flight::response()->status(422);
        self::renderForm($errors, $formValues);
        return;
      }

      $stockUpdate = $pdo->prepare(
        'UPDATE products
         SET stock_quantity = stock_quantity - :quantity_to_subtract,
             updated_at = CURRENT_TIMESTAMP
         WHERE id = :id
           AND stock_quantity >= :minimum_quantity' . self::activeProductClause()
      );
      $stockRestore = $pdo->prepare(
        'UPDATE products
         SET stock_quantity = stock_quantity + :quantity_to_add,
             updated_at = CURRENT_TIMESTAMP
         WHERE id = :id
           AND stock_quantity <= 4294967295 - :maximum_delta'
      );
      $newQuantities = $selectedStatusName === 'cancelled' ? [] : $requestedByProduct;
      foreach (array_unique(array_merge(array_keys($oldReservedQuantities), array_keys($newQuantities))) as $productId) {
        $difference = ($newQuantities[$productId] ?? 0) - ($oldReservedQuantities[$productId] ?? 0);
        if ($difference === 0) {
          continue;
        }

        if ($difference > 0) {
          $stockUpdate->execute([
            ':quantity_to_subtract' => $difference,
            ':minimum_quantity' => $difference,
            ':id' => $productId,
          ]);
          $updatedStock = $stockUpdate->rowCount() === 1;
        } else {
          $stockRestore->execute([
            ':quantity_to_add' => -$difference,
            ':maximum_delta' => -$difference,
            ':id' => $productId,
          ]);
          $updatedStock = $stockRestore->rowCount() === 1;
        }

        if (!$updatedStock) {
          $pdo->rollBack();
          Flight::response()->status(409);
          self::renderForm(
            ['_global' => 'Le stock a changé pendant l’enregistrement. Vérifiez les quantités et réessayez.'],
            $formValues
          );
          return;
        }
      }

      if ($orderId === null) {
        $order = $pdo->prepare(
          'INSERT INTO orders (customer_id, user_id, total_amount, status_id)
           VALUES (:customer_id, :user_id, :total_amount, :status_id)'
        );
        $order->execute([
          ':customer_id' => (int)$validatedCustomerId,
          ':user_id' => (int)$_SESSION['user_id'],
          ':total_amount' => self::fromCents($totalCents),
          ':status_id' => $pendingStatusId,
        ]);
        $orderId = (int)$pdo->lastInsertId();
        $success = 'created';
      } else {
        $order = $pdo->prepare(
          'UPDATE orders
           SET customer_id = :customer_id,
               total_amount = :total_amount,
               status_id = :status_id,
               updated_at = CURRENT_TIMESTAMP
           WHERE id = :id' . self::activeOrderClause()
        );
        $order->execute([
          ':customer_id' => (int)$validatedCustomerId,
          ':total_amount' => self::fromCents($totalCents),
          ':status_id' => $statusId,
          ':id' => $orderId,
        ]);
        $deleteLines = $pdo->prepare('DELETE FROM order_lines WHERE order_id = :order_id');
        $deleteLines->execute([':order_id' => $orderId]);
        $success = 'updated';

        if ($previousStatusId !== $statusId) {
          $history = $pdo->prepare(
            'INSERT INTO order_status_history
             (order_id, old_status_id, new_status_id, user_id)
             VALUES (:order_id, :old_status_id, :new_status_id, :user_id)'
          );
          $history->execute([
            ':order_id' => $orderId,
            ':old_status_id' => $previousStatusId,
            ':new_status_id' => $statusId,
            ':user_id' => (int)$_SESSION['user_id'],
          ]);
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

    if (!self::canManageOrders()) {
      Flight::redirect('/order-form.html?success=' . $success, 303);
      return;
    }
    Flight::redirect('/order-list.html?success=' . $success, 303);
  }

  public static function delete() {
    $data = Flight::request()->data->getData();
    if (!self::hasValidCsrfToken($data['csrf_token'] ?? null)) {
      Flight::response()->status(400);
      self::renderList(['_global' => 'Le formulaire a expiré. Rechargez la page et réessayez.']);
      return;
    }

    $orderId = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($orderId === false) {
      Flight::response()->status(422);
      self::renderList(['_global' => 'Identifiant de commande invalide.']);
      return;
    }

    $pdo = Flight::db();
    $pdo->beginTransaction();
    try {
      $order = $pdo->prepare(
        'SELECT o.id, os.name AS status_name
         FROM orders o
         JOIN order_statuses os ON os.id = o.status_id
         WHERE o.id = :id' . self::activeOrderClause('o')
      );
      $order->execute([':id' => $orderId]);
      $orderData = $order->fetch();
      if (!$orderData) {
        $pdo->rollBack();
        ErrorController::showNotFound('Cette commande n’existe plus.');
        return;
      }

      if ($orderData['status_name'] !== 'cancelled') {
        $lines = $pdo->prepare(
          'SELECT product_id, SUM(quantity) AS quantity
           FROM order_lines
           WHERE order_id = :order_id' . self::activeOrderLineClause() . '
           GROUP BY product_id'
        );
        $lines->execute([':order_id' => $orderId]);
        $restoreStock = $pdo->prepare(
          'UPDATE products
           SET stock_quantity = stock_quantity + :quantity_to_add,
               updated_at = CURRENT_TIMESTAMP
           WHERE id = :id
             AND stock_quantity <= 4294967295 - :maximum_delta'
        );
        foreach ($lines->fetchAll() as $line) {
          $quantity = (int)$line['quantity'];
          $restoreStock->execute([
            ':quantity_to_add' => $quantity,
            ':maximum_delta' => $quantity,
            ':id' => (int)$line['product_id'],
          ]);
          if ($restoreStock->rowCount() !== 1) {
            $pdo->rollBack();
            Flight::response()->status(409);
            self::renderList(['_global' => 'Le stock de cette commande ne peut pas être restauré.']);
            return;
          }
        }
      }

      if (DB_DRIVER === 'mysql') {
        $deleteLines = $pdo->prepare(
          'UPDATE order_lines SET deleted_at = CURRENT_TIMESTAMP WHERE order_id = :order_id' . self::activeOrderLineClause()
        );
        $deleteLines->execute([':order_id' => $orderId]);
        $deleteOrder = $pdo->prepare(
          'UPDATE orders SET deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
           WHERE id = :id' . self::activeOrderClause()
        );
      } else {
        $deleteOrder = $pdo->prepare('DELETE FROM orders WHERE id = :id');
      }
      $deleteOrder->execute([':id' => $orderId]);
      $pdo->commit();
    } catch (Throwable $exception) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      throw $exception;
    }

    Flight::redirect('/order-list.html?success=deleted', 303);
  }

  private static function renderList(array $errors = []) {
    self::ensureCsrfToken();

    $pdo = Flight::db();
    $statuses = $pdo->query(
      'SELECT id, name, label FROM order_statuses ORDER BY id'
    )->fetchAll();
    $filters = [
      'status' => is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '',
      'date_from' => is_string($_GET['date_from'] ?? null) ? trim($_GET['date_from']) : '',
      'date_to' => is_string($_GET['date_to'] ?? null) ? trim($_GET['date_to']) : '',
    ];

    if ($filters['status'] !== '' && !in_array($filters['status'], array_column($statuses, 'name'), true)) {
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
      'status' => 'os.label',
    ], 'date', 'desc', 'o.id');
    $where = ['1 = 1' . self::activeOrderClause('o')];
    $parameters = [];
    if ($filters['status'] !== '') {
      $where[] = 'os.name = :status';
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
    $perPage = 5;
    $pageButton = $_GET['page'] ?? 1;
    $page = filter_var($pageButton, FILTER_VALIDATE_INT);
    $page = $page !== false && $page >= 1 ? $page : 1;

    $totalStatement = $pdo->prepare(
      'SELECT COUNT(DISTINCT o.id)
       FROM orders o
       JOIN order_statuses os ON os.id = o.status_id
       JOIN customers c ON c.id = o.customer_id' . self::activeCustomerClause('c') . '
       WHERE ' . implode(' AND ', $where)
    );
    $totalStatement->execute($parameters);
    $totalOrders = (int)$totalStatement->fetchColumn();
    $totalPages = max(1, (int)ceil($totalOrders / $perPage));
    $page = min($page, $totalPages);

    $statement = $pdo->prepare(
      'SELECT o.id, o.order_date, o.total_amount, os.label AS status,
              c.first_name, c.last_name, COUNT(ol.id) AS line_count
       FROM orders o
       JOIN order_statuses os ON os.id = o.status_id
       JOIN customers c ON c.id = o.customer_id' . self::activeCustomerClause('c') . '
       LEFT JOIN order_lines ol ON ol.order_id = o.id' . self::activeOrderLineClause('ol') . '
       WHERE ' . implode(' AND ', $where) . '
       GROUP BY o.id, o.order_date, o.total_amount, os.label, c.first_name, c.last_name
       ORDER BY ' . $sort['order_by'] . '
       LIMIT ' . $perPage . ' OFFSET ' . ($perPage * ($page - 1))
    );

    $statement->execute($parameters);
    $orders = $statement->fetchAll();

    Flight::render('auth/orders/order-list', [
      'page' => $page,
      'totalPages' => $totalPages,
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
    $statuses = $pdo->query('SELECT id, name, label FROM order_statuses ORDER BY id')->fetchAll();
    if (!isset($values['status_id']) && empty($values['id']) && !isset($_GET['edit'])) {
      $values['status_id'] = (string)self::getOrderStatusId($pdo, 'pending');
    }

    if ($values === [] && isset($_GET['edit'])) {
      $orderId = filter_var($_GET['edit'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
      if ($orderId === false) {
        Flight::response()->status(400);
        $errors['_global'] = 'Identifiant de commande invalide.';
      } else {
        $order = $pdo->prepare(
          'SELECT id, customer_id, status_id FROM orders WHERE id = :id' . self::activeOrderClause()
        );
        $order->execute([':id' => $orderId]);
        $orderData = $order->fetch();
        if (!$orderData) {
          ErrorController::showNotFound('Cette commande n’existe plus.');
          return;
        } else {
          $lines = $pdo->prepare(
            'SELECT product_id, quantity
             FROM order_lines
             WHERE order_id = :order_id' . self::activeOrderLineClause() . '
             ORDER BY id'
          );
          $lines->execute([':order_id' => $orderId]);
          $values = [
            'id' => (string)$orderId,
            'customer_id' => (string)$orderData['customer_id'],
            'status_id' => (string)$orderData['status_id'],
            'items' => array_map(function ($line) {
              return [
                'product_id' => (string)$line['product_id'],
                'quantity' => (string)$line['quantity'],
              ];
            }, $lines->fetchAll()),
          ];
        }
      }
    }

    $customers = $pdo->query(
      'SELECT id, first_name, last_name
       FROM customers
       WHERE 1 = 1' . self::activeCustomerClause() . '
       ORDER BY last_name, first_name'
    )->fetchAll();

    if (!isset($values['items']) || $values['items'] === []) {
      $values['items'] = [['product_id' => '', 'quantity' => '1']];
    }

    $selectedProductIds = [];
    foreach ($values['items'] as $item) {
      $productId = filter_var($item['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
      if ($productId !== false) {
        $selectedProductIds[] = (int)$productId;
      }
    }
    $selectedProductIds = array_values(array_unique($selectedProductIds));
    $productSql = 'SELECT id, name, reference, price, stock_quantity, deleted_at
                   FROM products
                   WHERE (stock_quantity > 0' . self::activeProductClause() . ')';
    $productParameters = [];
    if ($selectedProductIds !== []) {
      $placeholders = [];
      foreach ($selectedProductIds as $index => $productId) {
        $placeholder = ':selected_product_' . $index;
        $placeholders[] = $placeholder;
        $productParameters[$placeholder] = $productId;
      }
      $productSql .= ' OR id IN (' . implode(', ', $placeholders) . ')';
    }
    $productSql .= ' ORDER BY name';
    $productQuery = $pdo->prepare($productSql);
    $productQuery->execute($productParameters);
    $products = $productQuery->fetchAll();

    $currentStatus = null;
    $statusOptions = $statuses;
    $canChangeStatus = !empty($values['id']) && self::canManageOrders();
    if (!empty($values['id'])) {
      $currentStatusQuery = $pdo->prepare(
        'SELECT os.id, os.name, os.label
         FROM orders o
         JOIN order_statuses os ON os.id = o.status_id
         WHERE o.id = :id' . self::activeOrderClause('o')
      );
      $currentStatusQuery->execute([':id' => (int)$values['id']]);
      $currentStatus = $currentStatusQuery->fetch() ?: null;
      if ($canChangeStatus && $currentStatus !== null) {
        $allowedNames = array_merge(
          [$currentStatus['name']],
          OrderStatusTransition::allowedNext($currentStatus['name'])
        );
        $statusOptions = array_values(array_filter($statuses, function ($status) use ($allowedNames) {
          return in_array($status['name'], $allowedNames, true);
        }));
      }
    }

    Flight::render('auth/orders/order-form', [
      'customers' => $customers,
      'products' => $products,
      'statuses' => $statuses,
      'statusOptions' => $statusOptions,
      'currentStatus' => $currentStatus,
      'canChangeStatus' => $canChangeStatus,
      'errors' => $errors,
      'values' => $values,
      'csrfToken' => $_SESSION['orders_csrf_token'],
      'success' => $_GET['success'] ?? '',
    ]);
  }

  private static function canManageOrders() {
    return in_array((string)($_SESSION['user_role'] ?? ''), ['gestionnaire', 'administrateur', 'admin'], true);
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

  private static function getOrderStatusId(PDO $pdo, $name) {
    $statement = $pdo->prepare('SELECT id FROM order_statuses WHERE name = :name');
    $statement->execute([':name' => $name]);
    $statusId = $statement->fetchColumn();
    if ($statusId === false) {
      throw new RuntimeException('Le statut de commande "' . $name . '" est absent de la table order_statuses.');
    }

    return (int)$statusId;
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
