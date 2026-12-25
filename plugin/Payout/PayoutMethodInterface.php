<?php

namespace SimpleOfferwall\Payout;

if (!defined('ABSPATH')) {
  exit();
}

/** §12.1 */
interface PayoutMethodInterface
{
  public function getCode(): string;
  public function getLabel(): string;
  public function getFeePercent(): float;
  public function getMinAmount(): float;
  public function getMaxAmount(): float;
  public function isEnabledForUser(object $user): bool;
  /** true or an error message */
  public function validateDestination(string $destination, array $input = []): bool|string;
  /** Called when the admin approves. */
  public function initiate(object $payout): PayoutResult;
  /** Extra data for the SPA dropdown (brands, currencies, …). */
  public function describe(): array;
}
