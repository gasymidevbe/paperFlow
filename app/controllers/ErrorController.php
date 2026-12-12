<?php
class ErrorController {
  public static function showNotFound($message = 'La page demandée est introuvable.') {
    self::sendNotFound($message);
  }

  public static function showForbidden() {
    self::sendNotFound('La page demandée est introuvable.');
  }

  private static function sendNotFound($message) {
    $html = Flight::view()->fetch('errors/404', [
      'message' => $message,
    ]);

    Flight::response()
      ->clearBody()
      ->status(404)
      ->header('Content-Type', 'text/html; charset=UTF-8')
      ->write($html)
      ->send();
  }
}
