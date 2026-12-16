<?php

namespace SimpleOfferwall\Support;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Thrown by services; REST controllers turn it into a WP_Error with the given HTTP status.
 */
class ApiException extends \RuntimeException
{
  public function __construct(
    public readonly string $errorCode,
    string $message,
    public readonly int $status = 400,
    public readonly array $data = []
  ) {
    parent::__construct($message);
  }

  /**
   * Messages are HTML-escaped where they are thrown (esc_html__ / esc_html); the REST response is JSON
   * rendered as text by the SPA, so the entities are decoded back to plain text here.
   */
  public function plainMessage(): string
  {
    return wp_specialchars_decode($this->getMessage(), ENT_QUOTES);
  }

  public function toWpError(): \WP_Error
  {
    return new \WP_Error($this->errorCode, $this->plainMessage(), array_merge($this->data, ['status' => $this->status]));
  }
}
