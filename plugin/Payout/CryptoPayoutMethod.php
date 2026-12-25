<?php

namespace SimpleOfferwall\Payout;

use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

/** Crypto: manual fulfilment, admin pastes the on-chain tx hash (§12.3). */
class CryptoPayoutMethod extends AbstractPayoutMethod
{
  public function getCode(): string
  {
    return 'crypto';
  }

  public function getLabel(): string
  {
    return 'Crypto';
  }

  public function validateDestination(string $destination, array $input = []): bool|string
  {
    $coins = (array) Settings::get('crypto_currencies', []);
    if (empty($input['currency']) || !isset($coins[$input['currency']])) {
      return __('Please choose a cryptocurrency.', 'simple-offerwall-earn-rewards');
    }
    return preg_match('/^[A-Za-z0-9:_-]{26,100}$/', $destination) ? true : __('Please enter a valid wallet address.', 'simple-offerwall-earn-rewards');
  }

  public function describe(): array
  {
    $images = (array) Settings::get('payout_method_images', []);
    $coins = [];
    foreach ((array) Settings::get('crypto_currencies', []) as $code => $label) {
      $coins[] = ['code' => $code, 'label' => $label, 'image_url' => (string) ($images['crypto:' . $code] ?? '')];
    }
    return ['currencies' => Settings::get('crypto_currencies', []), 'currency_list' => $coins];
  }
}
