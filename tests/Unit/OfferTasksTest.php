<?php

use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Network\Parsers\AyetstudiosOfferwallApiParser;
use SimpleOfferwall\Network\Parsers\BitlabsOffersApiParser;
use SimpleOfferwall\Network\Parsers\ToroxApiParser;
use SimpleOfferwall\Services\OfferTasks;

final class OfferTasksTest extends TestCase
{
  private function provider(string $mode = 'share'): object
  {
    return (object) ['reward_share_pct' => null, 'extra_settings' => ['reward_mode' => $mode]];
  }

  public function test_static_api_tasks_are_usd_revenue(): void
  {
    $offer = (object) ['tasks' => [
      ['name' => 'Start playing', 'uuid' => 'A-1', 'payout' => 0, 'currency_amount' => 0],
      ['name' => 'Level 5', 'uuid' => 'a-2', 'payout' => 1, 'currency_amount' => 100, 'event_name' => 'lvl5'],
      ['name' => 'Level 10', 'payout_usd' => 2.5],
    ]];
    $tasks = OfferTasks::list($offer, $this->provider(), 70);
    $this->assertSame([0.0, 0.7, 1.75], array_column($tasks, 'reward_usd'));
    $this->assertSame([null, null, null], array_column($tasks, 'network_reward'), 'publisher revenue is never shown');
    $this->assertSame(1.0, OfferTasks::list($offer, $this->provider('currency'), 70)[1]['reward_usd']);
  }

  public function test_offer_details_show_coins_and_no_revenue(): void
  {
    $offer = (object) ['tasks' => [['name' => 'Level 50', 'uuid' => 'a', 'payout' => 0.22, 'currency_amount' => 220]]];
    [$t] = OfferTasks::forUser($offer, $this->provider(), 70);
    $this->assertSame(15, $t['coins'], '$0.22 x 70% at 100 coins per dollar, as credited');
    $this->assertSame(['key', 'name', 'coins', 'network_reward', 'completed'], array_keys($t));
    $this->assertSame(220, OfferTasks::forUser($offer, $this->provider('currency'), 70)[0]['coins'], 'currency mode credits the amount of the API');
    $this->assertNull(OfferTasks::forUser((object) ['tasks' => null, 'reward_usd' => '1'], null, 70));
  }

  public function test_offerwall_api_tasks_are_network_coins(): void
  {
    $row = (new AyetstudiosOfferwallApiParser())->parseOffer(ow_earn_reward_fixture('offerwall_api_offer.json'), 20);
    [$t] = OfferTasks::list((object) $row->toArray(), $this->provider(), 70);
    $this->assertNull($t['reward_usd'], 'no USD value to take a share of');
    $this->assertSame('56 Coins', $t['network_reward']);
    [$t] = OfferTasks::list((object) $row->toArray(), $this->provider('currency'), 70);
    $this->assertSame(0.56, $t['reward_usd']);
  }

  public function test_amounts_missing_from_the_task_list_come_from_the_raw_offer(): void
  {
    $torox = (new ToroxApiParser())->parseOffer(['offerId' => 1, 'events' => [
      ['orderId' => 2, 'eventName' => 'Level 5', 'payout' => 2, 'amount' => 300], ['orderId' => 1, 'eventName' => 'Open', 'payout' => 1, 'amount' => 100],
    ]], 1);
    $this->assertSame([0.7, 1.4], array_column(OfferTasks::list((object) $torox->toArray(), $this->provider(), 70), 'reward_usd'));
    $bitlabs = (new BitlabsOffersApiParser())->parseOffer(['id' => 2, 'events' => [['name' => 'Sign up', 'payout' => '1,000.5'], ['name' => 'Return', 'payout' => '12']]], 1);
    $this->assertSame([700.35, 8.4], array_column(OfferTasks::list((object) $bitlabs->toArray(), $this->provider(), 70), 'reward_usd'));
  }

  public function test_keys_are_stable_and_unique(): void
  {
    $a = OfferTasks::list((object) ['tasks' => [['name' => 'Spin'], ['name' => 'Buy', 'uuid' => 'X'], ['name' => 'Spin']]], null, 70);
    $b = OfferTasks::list((object) ['tasks' => [['name' => 'Purchase', 'uuid' => 'x'], ['name' => 'spin ']]], null, 70);
    $this->assertCount(3, array_unique(array_column($a, 'key')));
    $this->assertSame([$a[1]['key'], $a[0]['key']], array_column($b, 'key'), 'survives reordering and renaming');
  }

  public function test_an_offer_without_tasks_is_one_task(): void
  {
    [$t] = OfferTasks::list((object) ['tasks' => null, 'reward_usd' => '0.8400'], null, 70);
    $this->assertSame([OfferTasks::WHOLE_OFFER, 0.84], [$t['key'], $t['reward_usd']]);
    $this->assertNull(OfferTasks::list((object) ['reward_usd' => '0.0000'], null, 70)[0]['reward_usd']);
  }

  public function test_postbacks_are_matched_to_tasks(): void
  {
    [$t] = OfferTasks::list((object) ['tasks' => [['name' => 'Level 5', 'uuid' => 'U-1']]], null, 70);
    $this->assertTrue(OfferTasks::isNamedIn($t, ['task_uuid' => 'u-1']));
    $this->assertTrue(OfferTasks::isNamedIn($t, ['event' => 'Level 5']), 'Torox names the event');
    $this->assertFalse(OfferTasks::isNamedIn($t, ['task_name' => 'Level 50', 'offer_name' => 'Level 5']));
    $this->assertFalse(OfferTasks::isNamedIn($t, null));
  }
}
