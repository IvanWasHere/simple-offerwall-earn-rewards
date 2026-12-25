<?php

namespace SimpleOfferwall\Payout;

use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

abstract class AbstractPayoutMethod implements PayoutMethodInterface
{
  protected function cfg(string $key, $default = null)
  {
    $all = (array) Settings::get('payout_methods', []);
    return $all[$this->getCode()][$key] ?? $default;
  }

  public function getFeePercent(): float
  {
    return (float) $this->cfg('fee_pct', 0);
  }

  public function getMinAmount(): float
  {
    return max((float) $this->cfg('min', 5), (float) Settings::get('min_payout_usd', 5));
  }

  public function getMaxAmount(): float
  {
    return min((float) $this->cfg('max', 250), (float) Settings::get('max_payout_usd', 250));
  }

  public function isEnabledForUser(object $user): bool
  {
    return (bool) $this->cfg('enabled', true) && $user->status === 'active';
  }

  public function initiate(object $payout): PayoutResult
  {
    return new PayoutResult('approved');
  }

  public function describe(): array
  {
    return [];
  }
}
