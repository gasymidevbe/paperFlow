<?php
class UserRepository {
  private $pdo;
  public function __construct(PDO $pdo) { $this->pdo = $pdo; }

  public function emailExists($email) {
    $st = $this->pdo->prepare("SELECT 1 FROM users WHERE email=? LIMIT 1");
    $st->execute([(string)$email]);
    return (bool)$st->fetchColumn();
  }

  public function findByEmail($email) {
    $st = $this->pdo->prepare("
      SELECT id, name, email, password, role
      FROM users
      WHERE LOWER(email) = LOWER(?)
      LIMIT 1
    ");
    $st->execute([(string)$email]);
    $user = $st->fetch();
    return $user ?: null;
  }

  public function create($name, $email, $hash, $role = 'utilisateur') {
    $st = $this->pdo->prepare("
      INSERT INTO users(name, email, password, role)
      VALUES(?,?,?,?)
    ");
    $st->execute([(string)$name, (string)$email, (string)$hash, (string)$role]);
    return $this->pdo->lastInsertId();
  }
}
