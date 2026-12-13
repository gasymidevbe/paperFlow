<?php
class PasswordResetService {
  private const TOKEN_LIFETIME_SECONDS = 1800;
  private const RATE_LIMIT = 3;
  private const RATE_WINDOW_SECONDS = 3600;

  private $pdo;

  public function __construct(PDO $pdo) {
    $this->pdo = $pdo;
  }

  public function requestReset($email, $baseUrl, $logPath) {
    $email = strtolower(trim((string)$email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      return;
    }

    $now = gmdate('Y-m-d H:i:s');
    $cutoff = gmdate('Y-m-d H:i:s', time() - self::RATE_WINDOW_SECONDS);
    $emailHash = hash('sha256', $email);

    $deleteOldRequests = $this->pdo->prepare(
      'DELETE FROM password_reset_requests WHERE requested_at < :cutoff'
    );
    $deleteOldRequests->execute([':cutoff' => $cutoff]);

    $countRequests = $this->pdo->prepare(
      'SELECT COUNT(*) FROM password_reset_requests
       WHERE email_hash = :email_hash AND requested_at >= :cutoff'
    );
    $countRequests->execute([':email_hash' => $emailHash, ':cutoff' => $cutoff]);
    if ((int)$countRequests->fetchColumn() >= self::RATE_LIMIT) {
      return;
    }

    $recordRequest = $this->pdo->prepare(
      'INSERT INTO password_reset_requests (email_hash, requested_at)
       VALUES (:email_hash, :requested_at)'
    );
    $recordRequest->execute([':email_hash' => $emailHash, ':requested_at' => $now]);

    $findUser = $this->pdo->prepare(
      'SELECT id FROM users
       WHERE LOWER(email) = LOWER(:email) AND deleted_at IS NULL
       LIMIT 1'
    );
    $findUser->execute([':email' => $email]);
    $userId = $findUser->fetchColumn();
    if ($userId === false) {
      return;
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $expiresAt = gmdate('Y-m-d H:i:s', time() + self::TOKEN_LIFETIME_SECONDS);
    $resetUrl = rtrim((string)$baseUrl, '/') . '/reset-password?token=' . rawurlencode($token);

    $this->pdo->beginTransaction();
    try {
      $invalidatePreviousTokens = $this->pdo->prepare(
        'UPDATE password_reset_tokens
         SET used_at = :used_at
         WHERE user_id = :user_id AND used_at IS NULL'
      );
      $invalidatePreviousTokens->execute([':used_at' => $now, ':user_id' => (int)$userId]);

      $saveToken = $this->pdo->prepare(
        'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at, created_at)
         VALUES (:user_id, :token_hash, :expires_at, :created_at)'
      );
      $saveToken->execute([
        ':user_id' => (int)$userId,
        ':token_hash' => $tokenHash,
        ':expires_at' => $expiresAt,
        ':created_at' => $now,
      ]);

      $this->appendResetLink($logPath, $resetUrl, $now);
      $this->pdo->commit();
    } catch (Throwable $exception) {
      if ($this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
      throw $exception;
    }
  }

  public function isTokenValid($token) {
    if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
      return false;
    }

    $statement = $this->pdo->prepare(
      'SELECT 1 FROM password_reset_tokens
       WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > :now
       LIMIT 1'
    );
    $statement->execute([
      ':token_hash' => hash('sha256', $token),
      ':now' => gmdate('Y-m-d H:i:s'),
    ]);
    return (bool)$statement->fetchColumn();
  }

  public function resetPassword($token, $passwordHash) {
    if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
      return false;
    }

    $now = gmdate('Y-m-d H:i:s');
    $tokenHash = hash('sha256', $token);
    $this->pdo->beginTransaction();
    try {
      $consumeToken = $this->pdo->prepare(
        'UPDATE password_reset_tokens
         SET used_at = :used_at
         WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > :now'
      );
      $consumeToken->execute([
        ':used_at' => $now,
        ':token_hash' => $tokenHash,
        ':now' => $now,
      ]);
      if ($consumeToken->rowCount() !== 1) {
        $this->pdo->rollBack();
        return false;
      }

      $findUser = $this->pdo->prepare(
        'SELECT user_id FROM password_reset_tokens WHERE token_hash = :token_hash'
      );
      $findUser->execute([':token_hash' => $tokenHash]);
      $userId = $findUser->fetchColumn();
      if ($userId === false) {
        throw new RuntimeException('Le compte lié au jeton de réinitialisation est introuvable.');
      }

      $updatePassword = $this->pdo->prepare(
        'UPDATE users
         SET password = :password, updated_at = :updated_at
         WHERE id = :user_id AND deleted_at IS NULL'
      );
      $updatePassword->execute([
        ':password' => $passwordHash,
        ':updated_at' => $now,
        ':user_id' => (int)$userId,
      ]);
      if ($updatePassword->rowCount() !== 1) {
        throw new RuntimeException('Le compte lié au jeton de réinitialisation est introuvable.');
      }

      $this->pdo->commit();
      return true;
    } catch (Throwable $exception) {
      if ($this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
      throw $exception;
    }
  }

  private function appendResetLink($logPath, $resetUrl, $createdAt) {
    $directory = dirname($logPath);
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
      throw new RuntimeException('Impossible de créer le dossier du journal de réinitialisation.');
    }

    $handle = fopen($logPath, 'ab');
    if ($handle === false) {
      throw new RuntimeException('Impossible d’ouvrir le journal de réinitialisation.');
    }

    try {
      if (!flock($handle, LOCK_EX)) {
        throw new RuntimeException('Impossible de verrouiller le journal de réinitialisation.');
      }
      if (!chmod($logPath, 0600)) {
        throw new RuntimeException('Impossible de protéger le journal de réinitialisation.');
      }
      $line = $createdAt . ' ' . $resetUrl . PHP_EOL;
      $written = 0;
      while ($written < strlen($line)) {
        $bytes = fwrite($handle, substr($line, $written));
        if ($bytes === false || $bytes === 0) {
          throw new RuntimeException('Impossible d’écrire le lien de réinitialisation.');
        }
        $written += $bytes;
      }
      if (!fflush($handle)) {
        throw new RuntimeException('Impossible de finaliser le journal de réinitialisation.');
      }
      flock($handle, LOCK_UN);
    } finally {
      fclose($handle);
    }
  }
}
