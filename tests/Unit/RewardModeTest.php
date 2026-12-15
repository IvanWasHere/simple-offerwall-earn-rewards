<?php

use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Services\RewardCalculator;

final class RewardModeTest extends TestCase
{
  public function test_share_mode_is_default(): void
  {
    $p = (object) ['reward_share_pct' => null, 'extra_settings' => []];
    $this->assertSame('share', RewardCalculator::mode($p));
    $this->assertSame(0.94, RewardCalculator::rewardUsd($p, 1.34, 32.21, 70)); // Appendix C.1
  }

  public function test_currency_mode_credits_network_coins(): void
  {
    // default rate 1 USD = 100 coins → 32.21 coins = $0.3221
    $p = (object) ['reward_share_pct' => null, 'extra_settings' => ['reward_mode' => 'currency']];
    $this->assertSame('currency', RewardCalculator::mode($p));
    $this->assertSame(0.3221, RewardCalculator::rewardUsd($p, 1.34, 32.21, 70));
    // no currency amount reported → falls back to the share
    $this->assertSame(0.94, RewardCalculator::rewardUsd($p, 1.34, null, 70));
  }
}
