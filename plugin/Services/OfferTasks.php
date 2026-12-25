<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Network\BitlabsDefaults;

if (!defined('ABSPATH')) {
  exit();
}

/** The tasks of an offer in one shape, whatever network they come from, with the reward a user gets for each. */
class OfferTasks
{
  /** Key of the only task of an offer whose network lists none (CPI offers, PrimeEarn). */
  public const WHOLE_OFFER = 'offer';

  /** Postback parameters in which networks name the completed task. */
  private const POSTBACK_PARAMS = ['task_uuid', 'task_id', 'task_name', 'goalid', 'goalname', 'event', 'event_name'];

  /**
   * reward_usd is null when it can't be derived (the network reports coins but the reward share needs USD);
   * network_reward is then the network's own text, e.g. "204 Points".
   *
   * @return array<int, array{key: string, name: string, reward_usd: ?float, network_reward: ?string, completed: bool, ids: string[]}>
   */
  public static function list(object $offer, ?object $provider, float $globalSharePct): array
  {
    // `tasks` amounts are USD revenue, `cpe_instructions` amounts are network coins
    $inUsd = !empty($offer->tasks) && is_array($offer->tasks);
    $source = $inUsd ? $offer->tasks : (is_array($offer->cpe_instructions ?? null) ? $offer->cpe_instructions : []);
    $events = $inUsd ? self::rawEvents($offer) : [];
    $out = [];
    $used = [];
    foreach ($source as $t) {
      $t = is_string($t) ? ['name' => $t] : $t;
      if (!is_array($t)) {
        continue;
      }
      $name = '';
      foreach (['name', 'title', 'description', 'task', 'event_name'] as $f) {
        $name = $name !== '' || !is_scalar($t[$f] ?? null) ? $name : trim(wp_strip_all_tags((string) $t[$f]));
      }
      if ($name === '') {
        continue;
      }
      if ($inUsd) {
        $event = isset($events[self::norm($name)]) ? (array) array_shift($events[self::norm($name)]) : [];
        $usd = BitlabsDefaults::number($t['payout_usd'] ?? $t['payout'] ?? $event['payout'] ?? null);
        $coins = BitlabsDefaults::number($t['currency_amount'] ?? $event['amount'] ?? $event['points'] ?? null);
      } else {
        $usd = null;
        $coins = BitlabsDefaults::number($t['payout'] ?? null);
      }
      $uuid = is_scalar($t['uuid'] ?? null) ? (string) $t['uuid'] : '';
      $key = substr(sha1(self::norm($uuid !== '' ? $uuid : $name)), 0, 16);
      $used[$key] = ($used[$key] ?? 0) + 1;
      $out[] = [
        'key' => $used[$key] > 1 ? $key . '-' . $used[$key] : $key,
        'name' => mb_substr($name, 0, 255),
        'reward_usd' => self::reward($provider, $usd, $coins, $globalSharePct),
        'network_reward' => !$inUsd && $coins ? trim(rtrim(rtrim(number_format($coins, 2, '.', ''), '0'), '.') . ' ' . (is_scalar($t['currency'] ?? null) ? $t['currency'] : '')) : null,
        'completed' => ($t['completed'] ?? false) === true || ($t['status'] ?? '') === 'completed',
        'ids' => array_values(array_filter([self::norm($uuid), self::norm($name), is_scalar($t['event_name'] ?? null) ? self::norm((string) $t['event_name']) : ''], 'strlen')),
      ];
    }
    if ($out) {
      return $out;
    }
    $reward = (float) ($offer->reward_usd ?? 0);
    return [[
      'key' => self::WHOLE_OFFER,
      'name' => __('Complete the offer', 'simple-offerwall-earn-rewards'),
      'reward_usd' => $reward > 0 ? round($reward, 4) : null,
      'network_reward' => $reward > 0 ? null : ($offer->payout_name ?? null),
      'completed' => false,
      'ids' => [],
    ]];
  }

  /** What the offer details show per task: the reward the user is credited, never our revenue. Null when the network lists no tasks. */
  public static function forUser(object $offer, ?object $provider, float $globalSharePct): ?array
  {
    $tasks = self::list($offer, $provider, $globalSharePct);
    if ($tasks[0]['key'] === self::WHOLE_OFFER) {
      return null;
    }
    return array_map(fn($t) => [
      'key' => $t['key'],
      'name' => $t['name'],
      'coins' => $t['reward_usd'] !== null ? CoinLedger::toCoins($t['reward_usd']) : null,
      'network_reward' => $t['reward_usd'] !== null ? null : $t['network_reward'],
      'completed' => $t['completed'],
    ], $tasks);
  }

  /** Does a postback (raw parameters) name this task? */
  public static function isNamedIn(array $task, $rawPostback): bool
  {
    foreach (is_array($rawPostback) ? $rawPostback : [] as $param => $value) {
      if (is_scalar($value) && in_array(strtolower((string) $param), self::POSTBACK_PARAMS, true) && in_array(self::norm((string) $value), $task['ids'], true)) {
        return true;
      }
    }
    return false;
  }

  private static function reward(?object $provider, ?float $usd, ?float $coins, float $sharePct): ?float
  {
    $reward = RewardCalculator::rewardUsd($provider, (float) $usd, $coins, $sharePct);
    if ($reward > 0) {
      return $reward;
    }
    return $usd !== null || $coins === 0.0 ? 0.0 : null;
  }

  /** Torox and BitLabs keep the event amounts out of `tasks` (publisher revenue); read them from the raw offer. */
  private static function rawEvents(object $offer): array
  {
    $raw = is_array($offer->raw_payload ?? null) ? $offer->raw_payload : [];
    $events = array_values(array_filter((array) ($raw['events'] ?? []), 'is_array'));
    usort($events, fn($a, $b) => (int) ($a['orderId'] ?? 0) <=> (int) ($b['orderId'] ?? 0));
    $byName = [];
    foreach ($events as $e) {
      $byName[self::norm((string) ($e['eventName'] ?? $e['name'] ?? ''))][] = $e;
    }
    return $byName;
  }

  private static function norm(string $s): string
  {
    return mb_strtolower(trim(wp_strip_all_tags($s)));
  }
}
