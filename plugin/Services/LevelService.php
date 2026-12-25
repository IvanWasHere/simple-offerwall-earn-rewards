<?php

namespace SimpleOfferwall\Services;

if (!defined('ABSPATH')) {
  exit();
}

/** XP & levels: 1 XP per coin earned; level n needs base × n² XP. Pure. */
class LevelService
{
  public static function level(int $xp, int $base = 100): int
  {
    return $xp <= 0 ? 0 : (int) floor(sqrt($xp / max(1, $base)));
  }

  /** @return array{xp:int, level:int, level_xp:int, next_level_xp:int, progress:float, xp_to_next:int} */
  public static function describe(int $xp, int $base = 100): array
  {
    $lvl = self::level($xp, $base);
    $cur = $base * $lvl * $lvl;
    $next = $base * ($lvl + 1) * ($lvl + 1);
    return [
      'xp' => $xp,
      'level' => $lvl,
      'level_xp' => $cur,
      'next_level_xp' => $next,
      'xp_to_next' => max(0, $next - $xp),
      'progress' => $next > $cur ? round(($xp - $cur) / ($next - $cur), 4) : 0.0,
    ];
  }

  /** Base daily bonus for a level from a {minLevel: coins} map. */
  public static function baseBonus(int $level, array $map): int
  {
    $best = 0;
    ksort($map, SORT_NUMERIC);
    foreach ($map as $min => $coins) {
      if ($level >= (int) $min) {
        $best = (int) $coins;
      }
    }
    return $best;
  }

  /** Multiplier for a streak day (1-based); the last entry applies to every later day. */
  public static function multiplier(int $day, array $multipliers): float
  {
    if (!$multipliers) {
      return 1.0;
    }
    $i = max(0, min(count($multipliers) - 1, $day - 1));
    return (float) $multipliers[$i];
  }
}
