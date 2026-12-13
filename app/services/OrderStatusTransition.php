<?php
class OrderStatusTransition {
  private const ALLOWED = [
    'draft' => ['validated', 'cancelled'],
    'pending' => ['validated', 'cancelled'],
    'validated' => ['delivered', 'cancelled'],
    'delivered' => [],
    'cancelled' => [],
  ];

  public static function allows($from, $to) {
    return in_array((string)$to, self::ALLOWED[(string)$from] ?? [], true);
  }

  public static function allowedNext($from) {
    return self::ALLOWED[(string)$from] ?? [];
  }
}
