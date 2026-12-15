<?php

use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Services\LevelService;

final class LevelServiceTest extends TestCase
{
  public function test_levels(): void
  {
    $this->assertSame(0, LevelService::level(0));
    $this->assertSame(0, LevelService::level(99));
    $this->assertSame(1, LevelService::level(100));
    $this->assertSame(2, LevelService::level(400));
    $this->assertSame(10, LevelService::level(10000));
    $d = LevelService::describe(250);
    $this->assertSame(1, $d['level']);
    $this->assertSame(400, $d['next_level_xp']);
    $this->assertSame(150, $d['xp_to_next']);
    $this->assertEqualsWithDelta(0.5, $d['progress'], 0.0001);
  }

  public function test_base_bonus_and_multiplier(): void
  {
    $map = ['0' => 10, '10' => 20, '20' => 30, '100' => 100];
    $this->assertSame(10, LevelService::baseBonus(0, $map));
    $this->assertSame(20, LevelService::baseBonus(15, $map));
    $this->assertSame(100, LevelService::baseBonus(250, $map));
    $m = [1, 1.2, 1.4, 1.6, 1.8, 2, 2.5];
    $this->assertSame(1.0, LevelService::multiplier(1, $m));
    $this->assertSame(2.0, LevelService::multiplier(6, $m));
    $this->assertSame(2.5, LevelService::multiplier(7, $m));
    $this->assertSame(2.5, LevelService::multiplier(40, $m), 'last multiplier holds for every later day');
  }
}
