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

  public function create($name, $email, $hash, $role = 'utilisateur') {
    $roleStatement = $this->pdo->prepare('SELECT id FROM roles WHERE name = ? LIMIT 1');
    $roleStatement->execute([(string)$role]);
    $roleId = $roleStatement->fetchColumn();

    if ($roleId === false) {
      throw new RuntimeException('The requested user role does not exist.');
    }

    $st = $this->pdo->prepare("
      INSERT INTO users(name, email, password, role_id)
      VALUES(?,?,?,?)
    ");
    $st->execute([(string)$name, (string)$email, (string)$hash, (int)$roleId]);
    return $this->pdo->lastInsertId();
  }
}
