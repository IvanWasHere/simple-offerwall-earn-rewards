<?php

namespace SimpleOfferwall\Services;

if (!defined('ABSPATH')) {
  exit();
}

final class HandleResult
{
  public function __construct(public string $status, public array $detail = [])
  {
  }

  public function toArray(): array
  {
    return ['status' => $this->status] + $this->detail;
  }
}
