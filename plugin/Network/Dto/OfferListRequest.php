<?php

namespace SimpleOfferwall\Network\Dto;

if (!defined('ABSPATH')) {
  exit();
}

final class OfferListRequest
{
  public function __construct(
    public string $ip,
    public string $userAgent,
    public string $language = '',
    public ?string $clientHints = null,
    public ?int $deviceId = null,
    public string $sort = 'epc',
    public int $num = 20,
  ) {
  }
}
