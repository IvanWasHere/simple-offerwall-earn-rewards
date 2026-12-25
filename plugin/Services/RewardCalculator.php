<?php

namespace SimpleOfferwall\Services;

if (!defined('ABSPATH')) {
  exit();
}

/** reward_usd = payout_usd × reward share % (provider override → global default), §5.12/§11.3. */
class RewardCalculator
{
  public static function sharePct(?object $provider, float $globalDefault): float
  {
    $pct = $provider->reward_share_pct ?? null;
    return $pct !== null && $pct !== '' ? (float) $pct : $globalDefault;
  }

  /** 'currency' = credit the network-reported virtual currency (coins); default 'share'. */
  public static function mode(?object $provider): string
  {
    $extra = is_array($provider->extra_settings ?? null) ? $provider->extra_settings : [];
    return ($extra['reward_mode'] ?? 'share') === 'currency' ? 'currency' : 'share';
  }

  /**
   * USD credited to the user for a conversion / shown for a card:
   * share mode → payout_usd × share %; currency mode → network coins ÷ coin rate.
   */
  public static function rewardUsd(?object $provider, float $payoutUsd, ?float $networkCoins, float $globalSharePct): float
  {
    if (self::mode($provider) === 'currency' && $networkCoins !== null && $networkCoins > 0) {
      return round($networkCoins / CoinLedger::rate(), 4);
    }
    return self::compute($payoutUsd, self::sharePct($provider, $globalSharePct));
  }

  public static function compute(float $payoutUsd, float $sharePct): float
  {
    if ($payoutUsd <= 0) {
      return 0.0;
    }
    return round($payoutUsd * max(0, min(100, $sharePct)) / 100, 2);
  }
}
