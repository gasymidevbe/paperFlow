<?php
class UserRepository {
  private $pdo;
  public function __construct(PDO $pdo) { $this->pdo = $pdo; }

  public function emailExists($email) {
    $st = $this->pdo->prepare("SELECT 1 FROM users WHERE LOWER(email)=LOWER(?) LIMIT 1");
    $st->execute([(string)$email]);
    return (bool)$st->fetchColumn();
  }

  public function findByEmail($email) {
    $st = $this->pdo->prepare("
      SELECT users.id, users.name, users.email, users.password, roles.name AS role
      FROM users
      JOIN roles ON roles.id = users.role_id
      WHERE LOWER(users.email) = LOWER(?)
      LIMIT 1
    ");
    $st->execute([(string)$email]);
    $user = $st->fetch();
    return $user ?: null;
  }

  public function findById($id) {
    $st = $this->pdo->prepare(
      'SELECT users.id, users.name, users.email, users.password, roles.name AS role
       FROM users
       JOIN roles ON roles.id = users.role_id
       WHERE users.id = ? AND users.deleted_at IS NULL
       LIMIT 1'
    );
    $st->execute([(int)$id]);
    $user = $st->fetch();
    return $user ?: null;
  }

  public function emailExistsForOtherUser($email, $userId) {
    $st = $this->pdo->prepare(
      'SELECT 1 FROM users
       WHERE LOWER(email) = LOWER(?) AND id <> ? AND deleted_at IS NULL
       LIMIT 1'
    );
    $st->execute([(string)$email, (int)$userId]);
    return (bool)$st->fetchColumn();
  }

  public function updateProfile($userId, $name, $email) {
    $st = $this->pdo->prepare(
      'UPDATE users
       SET name = ?, email = ?, updated_at = CURRENT_TIMESTAMP
       WHERE id = ? AND deleted_at IS NULL'
    );
    $st->execute([(string)$name, (string)$email, (int)$userId]);
    return $this->findById($userId) !== null;
  }

  public function updatePassword($userId, $passwordHash) {
    $st = $this->pdo->prepare(
      'UPDATE users
       SET password = ?, updated_at = CURRENT_TIMESTAMP
       WHERE id = ? AND deleted_at IS NULL'
    );
    $st->execute([(string)$passwordHash, (int)$userId]);
    return $st->rowCount() > 0;
  }

  public function create($name, $email, $hash, $role = 'utilisateur') {
    $roleAliases = [
      'utilisateur' => ['customer', 'utilisateur'],
      'customer' => ['customer', 'utilisateur'],
      'administrateur' => ['admin', 'administrateur'],
      'admin' => ['admin', 'administrateur'],
      'gestionnaire' => ['gestionnaire'],
    ];
    $candidates = $roleAliases[strtolower((string)$role)] ?? [(string)$role];
    $roleId = false;
    $canonicalRole = null;
    foreach ($candidates as $candidate) {
      $roleStatement = $this->pdo->prepare('SELECT id FROM roles WHERE name = ? LIMIT 1');
      $roleStatement->execute([$candidate]);
      $roleId = $roleStatement->fetchColumn();
      if ($roleId !== false) {
        $canonicalRole = $candidate;
        break;
      }
    }

    if ($roleId === false) {
      throw new RuntimeException('The requested user role does not exist.');
    }

    $legacyRole = [
      'customer' => 'utilisateur',
      'utilisateur' => 'utilisateur',
      'admin' => 'administrateur',
      'administrateur' => 'administrateur',
      'gestionnaire' => 'gestionnaire',
    ][$canonicalRole] ?? $canonicalRole;

    $hasLegacyRoleColumn = false;
    if (defined('DB_DRIVER') && DB_DRIVER === 'sqlite') {
      foreach ($this->pdo->query('PRAGMA table_info(users)') as $column) {
        if ($column['name'] === 'role') {
          $hasLegacyRoleColumn = true;
          break;
        }
      }
    }

    if ($hasLegacyRoleColumn) {
      $st = $this->pdo->prepare(
        'INSERT INTO users (name, email, password, role_id, role) VALUES (?, ?, ?, ?, ?)'
      );
      $st->execute([(string)$name, (string)$email, (string)$hash, (int)$roleId, $legacyRole]);
    } else {
      $st = $this->pdo->prepare(
        'INSERT INTO users (name, email, password, role_id) VALUES (?, ?, ?, ?)'
      );
      $st->execute([(string)$name, (string)$email, (string)$hash, (int)$roleId]);
    }
    return $this->pdo->lastInsertId();
  }
}
