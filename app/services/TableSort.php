<?php
class TableSort {
  public static function fromRequest(array $columns, $defaultKey, $defaultDirection, $tieBreaker) {
    $requestedKey = $_GET['sort'] ?? null;
    $validKey = is_string($requestedKey) && array_key_exists($requestedKey, $columns);
    $key = $validKey ? $requestedKey : $defaultKey;

    $requestedDirection = $_GET['direction'] ?? null;
    $direction = $validKey
      && is_string($requestedDirection)
      && in_array(strtolower($requestedDirection), ['asc', 'desc'], true)
      ? strtolower($requestedDirection)
      : $defaultDirection;

    return [
      'key' => $key,
      'direction' => $direction,
      'order_by' => $columns[$key] . ' ' . strtoupper($direction) . ', ' . $tieBreaker . ' ' . strtoupper($direction),
    ];
  }

  public static function link($key, array $sort) {
    $direction = $sort['key'] === $key && $sort['direction'] === 'asc' ? 'desc' : 'asc';
    $query = ['sort' => $key, 'direction' => $direction];
    foreach (['status', 'date_from', 'date_to', 'category'] as $filter) {
      if (isset($_GET[$filter]) && is_string($_GET[$filter]) && $_GET[$filter] !== '') {
        $query[$filter] = $_GET[$filter];
      }
    }
    if (isset($_GET['success']) && is_string($_GET['success'])) {
      $query['success'] = $_GET['success'];
    }
    return '?' . http_build_query($query);
  }

  public static function indicator($key, array $sort) {
    if ($sort['key'] !== $key) {
      return '';
    }
    return $sort['direction'] === 'asc' ? ' ↑' : ' ↓';
  }
}
