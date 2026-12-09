<?php
class DatabaseMigrator {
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
