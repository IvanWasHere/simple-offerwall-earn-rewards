<?php

namespace SimpleOfferwall\Support;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * wp_remote_* wrapper returning ['status' => int, 'body' => string, 'json' => ?array, 'error' => ?string].
 */
class HttpClient
{
  public function get(string $url, array $query = [], array $headers = [], int $timeout = 15): array
  {
    if ($query) {
      $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
    }
    $resp = wp_remote_get($url, ['timeout' => $timeout, 'headers' => $headers]);
    return $this->wrap($resp);
  }

  public function post(string $url, array $body, array $headers = [], int $timeout = 15, bool $json = false): array
  {
    $args = ['timeout' => $timeout, 'headers' => $headers, 'body' => $body];
    if ($json) {
      $args['headers']['Content-Type'] = 'application/json';
      $args['body'] = wp_json_encode($body);
    }
    return $this->wrap(wp_remote_post($url, $args));
  }

  private function wrap($resp): array
  {
    if (is_wp_error($resp)) {
      return ['status' => 0, 'body' => '', 'json' => null, 'error' => $resp->get_error_message()];
    }
    $body = (string) wp_remote_retrieve_body($resp);
    $json = json_decode($body, true);
    return [
      'status' => (int) wp_remote_retrieve_response_code($resp),
      'body' => $body,
      'json' => is_array($json) ? $json : null,
      'error' => null,
    ];
  }
}
