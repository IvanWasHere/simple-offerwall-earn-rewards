<?php

use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Network\Parsers\AyetstudiosOfferwallApiParser;
use SimpleOfferwall\Network\Parsers\AyetstudiosStaticApiParser;
use SimpleOfferwall\Services\OfferMatcher;

final class OfferTest extends TestCase
{
  public function test_offerwall_api_parser(): void
  {
    $row = (new AyetstudiosOfferwallApiParser())->parseOffer(ow_earn_reward_fixture('offerwall_api_offer.json'), 20);
    $this->assertSame(61, $row['network_offer_id']);
    $this->assertSame(20, $row['adslot_id']);
    $this->assertSame('cpe', $row['conversion_type']);
    $this->assertSame(697.0, $row['payout']);
    $this->assertSame('697 Coins', $row['payout_name']);
    $this->assertNull($row['payout_usd']);
    $this->assertSame('Coins', $row['currency_name']);
    $this->assertSame('ev_reg001', $row['cpe_instructions'][0]['event_name']);
    $this->assertSame('5', $row['cpe_progressbar_percentage']);
    $this->assertNull($row['tasks']);
    $this->assertSame(1, $row['require_reservation']);
    $this->assertSame('new', $row['offer_status']);
    $this->assertSame(['android', 'ios'], $row['platforms']);
    $this->assertStringStartsWith('https://www.ayetstudios.com/s2s/go/', $row['tracking_link_tpl']);
    $this->assertSame(61, $row['raw_payload']['id']);
  }

  public function test_static_api_parser(): void
  {
    [$cpi, $cpe] = ow_earn_reward_fixture('static_api_offers.json');
    $p = new AyetstudiosStaticApiParser();
    $a = $p->parseOffer($cpi, 30);
    $this->assertSame(1.2, $a['payout_usd']);
    $this->assertSame(120.0, $a['currency_amount']);
    $this->assertSame(100, $a['daily_cap']);
    $this->assertSame(['DE', 'AT'], $a['countries']);
    $this->assertSame('Intro', $a['introduction']);
    $this->assertNull($a['cpe_instructions']);
    $this->assertNull($a['payout']);
    $this->assertStringContainsString('{external_identifier}', $a['tracking_link_tpl']);
    $b = $p->parseOffer($cpe, 30);
    $this->assertCount(2, $b['tasks']);
    $this->assertSame([], $b['countries']);
  }

  private function offer(array $o): array
  {
    return $o + ['id' => 1, 'countries' => [], 'platforms' => [], 'devices' => [], 'daily_cap' => null, 'category' => 'incent', 'conversion_type' => 'cpi'];
  }

  public function test_targeting_matcher_de_android_phone(): void
  {
    $ctx = ['country' => 'DE', 'platform' => 'android', 'device' => 'phone', 'os_version' => '13', 'clicked_offer_ids' => [5], 'clicks_today' => [6 => 10]];
    $offers = [
      $this->offer(['id' => 1]),                                             // worldwide → yes
      $this->offer(['id' => 2, 'countries' => ['DE']]),                       // DE → yes
      $this->offer(['id' => 3, 'countries' => ['US']]),                       // US only → no
      $this->offer(['id' => 4, 'devices' => ['tablet']]),                     // tablet only → no
      $this->offer(['id' => 5]),                                             // already clicked → no
      $this->offer(['id' => 6, 'daily_cap' => 10]),                           // capped → no
      $this->offer(['id' => 7, 'devices' => ['phone'], 'platforms' => ['android']]), // yes
      $this->offer(['id' => 8, 'platforms' => ['ios']]),                       // no
      $this->offer(['id' => 9, 'min_android_version' => '14']),                // too old OS → no
    ];
    $ids = array_column(array_filter($offers, fn($o) => OfferMatcher::matches($o, $ctx)), 'id');
    $this->assertSame([1, 2, 7], array_values($ids));
  }

  public function test_computers_listed_as_pc_and_mac_match_desktop_users(): void
  {
    $both = $this->offer(['devices' => ['pc', 'mac']]);
    $this->assertTrue(OfferMatcher::matchesDevice($both, 'desktop', false));
    $this->assertTrue(OfferMatcher::matchesDevice($both, 'desktop', true));
    $this->assertFalse(OfferMatcher::matchesDevice($both, 'phone'), 'computers only');
    $this->assertFalse(OfferMatcher::matchesDevice($this->offer(['devices' => ['pc']]), 'desktop', true), 'Windows only');
    $this->assertTrue(OfferMatcher::matchesDevice($this->offer(['devices' => ['desktop']]), 'desktop', true));
    $this->assertFalse(OfferMatcher::matchesDevice($this->offer(['devices' => ['phone', 'tablet']]), 'desktop', false));
    $this->assertTrue(\SimpleOfferwall\Support\DeviceDetector::isMac('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)'));
    $this->assertFalse(\SimpleOfferwall\Support\DeviceDetector::isMac('Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X)'));
    $this->assertFalse(\SimpleOfferwall\Support\DeviceDetector::isMac('Mozilla/5.0 (Windows NT 10.0)', ['platform' => 'Windows']));
  }

  public function test_offers_for_the_users_other_devices(): void
  {
    $desktop = ['country' => 'DE', 'platform' => 'desktop', 'device' => 'desktop', 'is_mac' => false];
    $ios = $this->offer(['countries' => ['DE'], 'platforms' => ['ios'], 'devices' => ['phone', 'tablet'], 'min_ios_version' => '16']);
    $this->assertFalse(OfferMatcher::matches($ios, $desktop));
    $this->assertTrue(OfferMatcher::matchesUser($ios, $desktop));
    $this->assertFalse(OfferMatcher::matchesThisDevice($ios, $desktop));
    $this->assertSame(['iphone', 'ipad'], OfferMatcher::devicesFor($ios));
    $this->assertFalse(OfferMatcher::matchesUser(['countries' => ['US']] + $ios, $desktop), 'the country must still match');
    $this->assertFalse(OfferMatcher::matchesUser($ios, ['country' => null] + $desktop));
    $this->assertSame(['windows', 'mac'], OfferMatcher::devicesFor($this->offer(['platforms' => ['desktop', 'android', 'ios'], 'devices' => ['pc', 'mac']])));
    $ipad = ['platform' => 'iPadOS'];
    $mac = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15';
    $this->assertSame(['ios', 'tablet', false], [\SimpleOfferwall\Support\DeviceDetector::platform($mac, $ipad), \SimpleOfferwall\Support\DeviceDetector::deviceType($mac, $ipad), \SimpleOfferwall\Support\DeviceDetector::isMac($mac, $ipad)]);
  }

  public function test_device_lists_and_browser(): void
  {
    $o = $this->offer(['devices_blacklist' => [['make' => 'Google', 'model' => 'Pixel 7']]]);
    $this->assertFalse(OfferMatcher::matchesDeviceList($o, 'Google', 'Pixel 7'));
    $this->assertTrue(OfferMatcher::matchesDeviceList($o, 'Samsung', 'S23'));
    $w = $this->offer(['devices_whitelist' => [['make' => 'Samsung', 'model' => 'S23']]]);
    $this->assertFalse(OfferMatcher::matchesDeviceList($w, 'Google', 'Pixel 7'));
    $b = $this->offer(['browser_requirements' => [['browser' => 'chrome', 'min_version' => '100']]]);
    $this->assertTrue(OfferMatcher::matchesBrowser($b, ['name' => 'chrome', 'version' => '120.0']));
    $this->assertFalse(OfferMatcher::matchesBrowser($b, ['name' => 'firefox', 'version' => '120.0']));
  }

  public function test_click_url_substitution_and_custom_params(): void
  {
    $url = OfferMatcher::buildClickUrl('https://ayet.io/go/1?external_identifier={external_identifier}', 'sowpl-4287', ['custom_1' => 12, 'custom_2' => 4287, 'custom_3' => 30, 'custom_4' => 9001, 'custom_5' => 3]);
    $this->assertStringContainsString('external_identifier=sowpl-4287', $url);
    $this->assertStringContainsString('custom_1=12&custom_2=4287&custom_3=30&custom_4=9001&custom_5=3', $url);
    $this->assertStringNotContainsString('{external_identifier}', $url);
    $appended = OfferMatcher::buildClickUrl('https://ayet.io/go/2', 'sowpl-1', ['custom_1' => null]);
    $this->assertSame('https://ayet.io/go/2?external_identifier=sowpl-1', $appended);
  }

  public function test_click_url_always_sets_external_identifier_and_drops_unfilled_placeholders(): void
  {
    $base = 'https://www.ayetstudios.com/s2s/pub/1/2/3/3';
    $this->assertSame($base . '?external_identifier=sowpl-7&custom_2=7', OfferMatcher::buildClickUrl($base . '?external_identifier={subid}', 'sowpl-7', ['custom_2' => 7]));
    $this->assertSame(
      $base . '?external_identifier=sowpl-7&custom_2=7',
      OfferMatcher::buildClickUrl($base . '?external_identifier={subid}&gaid={gaid}&gaid_limited_tracking={gaid_limited_tracking}&idfa={idfa}', 'sowpl-7', ['custom_2' => 7])
    );
    $this->assertSame($base . '?a=1&external_identifier=sowpl-7', OfferMatcher::buildClickUrl($base . '?gaid={gaid}&a=1&idfa={idfa}&external_identifier={subid}', 'sowpl-7', []));
    $this->assertSame($base . '?external_identifier=sowpl-7', OfferMatcher::buildClickUrl($base . '?gaid={gaid}', 'sowpl-7', []));
  }

  public function test_sort(): void
  {
    $sorted = OfferMatcher::sort([['epc' => 0.1], ['epc' => 0.5], ['epc' => 0.3]], 'epc');
    $this->assertSame([0.5, 0.3, 0.1], array_column($sorted, 'epc'));
  }
}
