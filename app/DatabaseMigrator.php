<?php
class DatabaseMigrator {
  public static function migratePasswordReset(PDO $pdo) {
    if (DB_DRIVER === 'mysql') {
      $pdo->exec(
        'CREATE TABLE IF NOT EXISTS password_reset_tokens (
           id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
           user_id BIGINT UNSIGNED NOT NULL,
           token_hash CHAR(64) NOT NULL UNIQUE,
           expires_at DATETIME NOT NULL,
           used_at DATETIME NULL,
           created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
           FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
         )'
      );
      $pdo->exec(
        'CREATE TABLE IF NOT EXISTS password_reset_requests (
           id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
           email_hash CHAR(64) NOT NULL,
           requested_at DATETIME NOT NULL,
           INDEX idx_password_reset_requests_email_time (email_hash, requested_at)
         )'
      );
      return;
    }

    $pdo->exec(
      'CREATE TABLE IF NOT EXISTS password_reset_tokens (
         id INTEGER PRIMARY KEY AUTOINCREMENT,
         user_id INTEGER NOT NULL,
         token_hash TEXT NOT NULL UNIQUE,
         expires_at TEXT NOT NULL,
         used_at TEXT DEFAULT NULL,
         created_at TEXT NOT NULL,
         FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
       )'
    );
    $pdo->exec(
      'CREATE TABLE IF NOT EXISTS password_reset_requests (
         id INTEGER PRIMARY KEY AUTOINCREMENT,
         email_hash TEXT NOT NULL,
         requested_at TEXT NOT NULL
       )'
    );
    $pdo->exec(
      'CREATE INDEX IF NOT EXISTS idx_password_reset_requests_email_time
       ON password_reset_requests(email_hash, requested_at)'
    );
  }

  public static function migrateOrderStatusHistory(PDO $pdo) {
    if (DB_DRIVER === 'mysql') {
      $pdo->exec(
        'CREATE TABLE IF NOT EXISTS order_status_history (
           id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
           order_id BIGINT UNSIGNED NOT NULL,
           old_status_id BIGINT UNSIGNED NOT NULL,
           new_status_id BIGINT UNSIGNED NOT NULL,
           user_id BIGINT UNSIGNED NOT NULL,
           changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
           FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
           FOREIGN KEY (old_status_id) REFERENCES order_statuses(id) ON DELETE RESTRICT,
           FOREIGN KEY (new_status_id) REFERENCES order_statuses(id) ON DELETE RESTRICT,
           FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
         )'
      );
      return;
    }

    $pdo->exec(
      'CREATE TABLE IF NOT EXISTS order_status_history (
         id INTEGER PRIMARY KEY AUTOINCREMENT,
         order_id INTEGER NOT NULL,
         old_status_id INTEGER NOT NULL,
         new_status_id INTEGER NOT NULL,
         user_id INTEGER NOT NULL,
         changed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
         FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
         FOREIGN KEY (old_status_id) REFERENCES order_statuses(id) ON DELETE RESTRICT,
         FOREIGN KEY (new_status_id) REFERENCES order_statuses(id) ON DELETE RESTRICT,
         FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
       )'
    );
  }

  public static function migrateOrderStatuses(PDO $pdo) {
    if (DB_DRIVER !== 'sqlite') {
      return;
    }

    $pdo->exec(
      'CREATE TABLE IF NOT EXISTS order_statuses (
         id INTEGER PRIMARY KEY AUTOINCREMENT,
         name TEXT NOT NULL UNIQUE,
         label TEXT NOT NULL,
         description TEXT
       )'
    );

    $statuses = [
      ['draft', 'Brouillon'],
      ['pending', 'En attente'],
      ['validated', 'Validée'],
      ['delivered', 'Livrée'],
      ['cancelled', 'Annulée'],
    ];
    $insertStatus = $pdo->prepare(
      'INSERT OR IGNORE INTO order_statuses (name, label) VALUES (:name, :label)'
    );
    foreach ($statuses as [$name, $label]) {
      $insertStatus->execute([':name' => $name, ':label' => $label]);
    }

    $columns = [];
    foreach ($pdo->query('PRAGMA table_info(orders)') as $column) {
      $columns[$column['name']] = true;
    }
    if (!isset($columns['status_id'])) {
      $pdo->exec('ALTER TABLE orders ADD COLUMN status_id INTEGER REFERENCES order_statuses(id)');
    }

    $pendingStatusId = $pdo->query(
      "SELECT id FROM order_statuses WHERE name = 'pending'"
    )->fetchColumn();
    $updateStatus = $pdo->prepare('UPDATE orders SET status_id = :status_id WHERE id = :id AND status_id IS NULL');

    if (isset($columns['status'])) {
      $orders = $pdo->query('SELECT id, status FROM orders WHERE status_id IS NULL')->fetchAll();
      $statusNames = [
        'draft' => 'draft',
        'brouillon' => 'draft',
        'pending' => 'pending',
        'en attente' => 'pending',
        'validated' => 'validated',
        'validée' => 'validated',
        'validee' => 'validated',
        'validé' => 'validated',
        'valide' => 'validated',
        'delivered' => 'delivered',
        'livrée' => 'delivered',
        'livree' => 'delivered',
        'livré' => 'delivered',
        'livre' => 'delivered',
        'cancelled' => 'cancelled',
        'canceled' => 'cancelled',
        'annulée' => 'cancelled',
        'annulee' => 'cancelled',
        'annulé' => 'cancelled',
        'annule' => 'cancelled',
      ];
      $findStatus = $pdo->prepare('SELECT id FROM order_statuses WHERE name = :name');

      foreach ($orders as $order) {
        $legacyStatus = strtolower(trim((string)$order['status']));
        if (!isset($statusNames[$legacyStatus])) {
          throw new RuntimeException('Statut de commande inconnu pendant la migration: ' . $legacyStatus);
        }
        $findStatus->execute([':name' => $statusNames[$legacyStatus]]);
        $statusId = $findStatus->fetchColumn();
        if ($statusId === false) {
          throw new RuntimeException('Le statut de commande "' . $statusNames[$legacyStatus] . '" est absent.');
        }
        $updateStatus->execute([':status_id' => (int)$statusId, ':id' => (int)$order['id']]);
      }
    }

    $updateMissingStatuses = $pdo->prepare(
      'UPDATE orders SET status_id = :status_id WHERE status_id IS NULL'
    );
    $updateMissingStatuses->execute([':status_id' => (int)$pendingStatusId]);
  }

  public static function migrateRoleIds(PDO $pdo) {
    if (DB_DRIVER !== 'sqlite') {
      return;
    }

    $columns = [];
    foreach ($pdo->query('PRAGMA table_info(users)') as $column) {
      $columns[$column['name']] = true;
    }
    if (!isset($columns['role_id']) && !isset($columns['role'])) {
      throw new RuntimeException('La migration des rôles est impossible: la colonne users.role est absente.');
    }

    $roleRows = $pdo->query('SELECT id, name FROM roles')->fetchAll();
    $roleIds = [];
    foreach ($roleRows as $roleRow) {
      $roleIds[strtolower((string)$roleRow['name'])] = (int)$roleRow['id'];
    }

    $users = $pdo->query(
      'SELECT id, ' . (isset($columns['role']) ? 'role' : 'NULL AS role') .
      (isset($columns['role_id']) ? ', role_id' : ', NULL AS role_id') .
      ' FROM users'
    )->fetchAll();
    $updates = [];
    foreach ($users as $user) {
      if ($user['role_id'] !== null) {
        continue;
      }

      $legacyRole = strtolower(trim((string)$user['role']));
      $canonicalRole = match ($legacyRole) {
        'admin', 'administrateur', 'administrator' => ['admin', 'administrateur'],
        'gestionnaire', 'manager' => ['gestionnaire'],
        'customer', 'client', 'utilisateur', 'user' => ['customer', 'utilisateur'],
        default => throw new RuntimeException('Rôle utilisateur inconnu: ' . $legacyRole),
      };

      $roleId = null;
      foreach ($canonicalRole as $candidate) {
        if (isset($roleIds[$candidate])) {
          $roleId = $roleIds[$candidate];
          break;
        }
      }
      if ($roleId === null) {
        throw new RuntimeException('Le rôle correspondant à "' . $legacyRole . '" est absent de la table roles.');
      }
      $updates[] = [$roleId, (int)$user['id']];
    }

    if (!isset($columns['role_id'])) {
      $pdo->exec('ALTER TABLE users ADD COLUMN role_id INTEGER REFERENCES roles(id)');
    }
    if ($updates === []) {
      return;
    }

    $startedTransaction = !$pdo->inTransaction();
    if ($startedTransaction) {
      $pdo->beginTransaction();
    }
    try {
      $statement = $pdo->prepare('UPDATE users SET role_id = :role_id WHERE id = :id AND role_id IS NULL');
      foreach ($updates as [$roleId, $userId]) {
        $statement->execute([':role_id' => $roleId, ':id' => $userId]);
        if ($statement->rowCount() !== 1) {
          throw new RuntimeException('Impossible d’affecter un rôle à l’utilisateur #' . $userId . '.');
        }
      }
      if ($startedTransaction) {
        $pdo->commit();
      }
    } catch (Throwable $exception) {
      if ($startedTransaction && $pdo->inTransaction()) {
        $pdo->rollBack();
      }
      throw $exception;
    }
  }
}
