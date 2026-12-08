<?php
class UserService {
  private $repo;
  public function __construct(UserRepository $repo) { $this->repo = $repo; }

  public function register(array $values, $plainPassword) {
    $hash = password_hash((string)$plainPassword, PASSWORD_DEFAULT);
    return $this->repo->create(
      trim($values['prenom'] . ' ' . $values['nom']),
      $values['email'],
      $hash
    );
  }

  public function authenticate($email, $plainPassword) {
    $user = $this->repo->findByEmail(trim((string)$email));

    if (!$user || !password_verify((string)$plainPassword, $user['password'])) {
      return null;
    }

    return [
      'id' => (int)$user['id'],
      'name' => $user['name'],
      'email' => $user['email'],
      'role' => $user['role'],
    ];
  }
}
