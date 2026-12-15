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

  public function toWpError(): \WP_Error
  {
    return new \WP_Error($this->errorCode, $this->getMessage(), array_merge($this->data, ['status' => $this->status]));
  }
}
