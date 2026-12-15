<?php

use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Network\Parsers\PrimeearnOffersApiParser;
use SimpleOfferwall\Network\PrimeearnOffersAdapter;
use SimpleOfferwall\Services\PostbackParamMapper;
use SimpleOfferwall\Support\HttpClient;

if (!function_exists('rest_url')) {
  function rest_url($path = '') { return 'https://example.test/wp-json/' . ltrim((string) $path, '/'); }
}

/** Records requests and replies with queued responses. */
final class FakePrimeearnHttp extends HttpClient
{
  public array $calls = [];
  public array $replies = [];

  public function get(string $url, array $query = [], array $headers = [], int $timeout = 15): array
  {
    $this->calls[] = ['url' => $url, 'query' => $query];
    $json = array_shift($this->replies) ?? ['data' => []];
    return ['status' => 200, 'body' => json_encode($json), 'json' => $json, 'error' => null];
  }
}

final class PrimeearnOffersTest extends TestCase
{
  private function provider(): object
  {
    return (object) ['id' => 9, 'code' => 'primeearn_offers', 'provider_hash' => 'pe1234', 'extra_settings' => []];
  }

  private function adapter(?HttpClient $http = null): PrimeearnOffersAdapter
  {
    return new PrimeearnOffersAdapter($this->provider(), ['app_token' => 'TOKEN', 'app' => 'e4D2Xj4D73', 'salt' => 's3cret'], $http);
  }

  private function user(): object
  {
    return (object) ['id' => 42, 'external_identifier' => 'sowpl-42'];
  }

  /** List offer as documented (v1.6). */
  private function offer(): array
  {
    return [
      'id' => 'a1b2c3d4e5',
      'title' => 'Puzzle Quest',
      'icon' => 'https://cdn.example/icon.png',
      'large_image_url' => null,
      'genre' => 'Puzzle',
      'sub_genre' => 'Match 3',
      'category' => 'game',
      'platforms' => ['android', 'ios'],
      'reward' => 1200,
      'tracking_url' => 'https://t.primeearn.com/click/xyz',
      'ranking' => 87,
      'cpi' => null,
      'advertiser_cpm' => null,
      'cpa_total' => 12.5,
      'package_name' => 'com.example.puzzle',
    ];
  }

  public function test_parser_maps_list_offer(): void
  {
    $row = (new PrimeearnOffersApiParser())->parseOffer($this->offer(), 0)->toArray();
    $this->assertSame(PrimeearnOffersApiParser::numericId('a1b2c3d4e5'), $row['network_offer_id']);
    $this->assertGreaterThan(0, $row['network_offer_id']);
    $this->assertSame('Puzzle Quest', $row['name']);
    $this->assertSame('Puzzle', $row['category']);
    $this->assertSame('cpe', $row['conversion_type']);
    $this->assertSame(12.5, $row['payout_usd'], 'USD revenue = cpa_total');
    $this->assertSame(1200.0, $row['payout'], 'app-currency reward kept for currency mode');
    $this->assertSame(['android', 'ios'], $row['platforms']);
    $this->assertSame('com.example.puzzle', $row['store_id']);
    $this->assertSame('https://t.primeearn.com/click/xyz', $row['tracking_link_tpl']);
    $this->assertSame('a1b2c3d4e5', $row['raw_payload']['id'], 'hash kept for click-time lookups');
  }

  public function test_cpi_offer_and_non_game(): void
  {
    $row = (new PrimeearnOffersApiParser())->parseOffer(['cpi' => 0.8, 'cpa_total' => null, 'category' => 'other'] + $this->offer(), 0)->toArray();
    $this->assertSame('cpi', $row['conversion_type']);
    $this->assertSame(0.8, $row['payout_usd']);
    $this->assertSame('Other', $row['category']);
  }

  public function test_offer_list_request_and_vpn(): void
  {
    $http = new FakePrimeearnHttp();
    $http->replies = [['data' => [$this->offer(), ['id' => '', 'title' => 'broken']]], ['result' => 'error', 'type' => 'vpn_detected', 'data' => null]];
    $a = $this->adapter($http);
    $req = new \SimpleOfferwall\Network\Dto\OfferListRequest('203.0.113.9', 'Mozilla/5.0 (Linux; Android 14)', 'en', null, null, 'epc', 30);

    $list = $a->getOfferList($this->user(), $req);
    $this->assertCount(1, $list, 'offers without id / tracking_url are dropped');
    $call = $http->calls[0];
    $this->assertSame('https://partners.primeearn.com/TOKEN/api/v1/offers', $call['url']);
    $this->assertSame('e4D2Xj4D73', $call['query']['app']);
    $this->assertSame('sowpl-42', $call['query']['external_user_id']);
    $this->assertSame('API', $call['query']['output']);
    $this->assertSame('203.0.113.9', $call['query']['ip']);
    $this->assertSame('android', $call['query']['platform']);
    $this->assertSame(30, $call['query']['limit']);
    $this->assertSame(md5('sowpl-42s3cret'), $call['query']['shash']);

    $this->assertSame([], $a->getOfferList($this->user(), $req), 'vpn_detected = empty list, not an error');
  }

  public function test_resolve_click_url_fetches_fresh_link_with_subids(): void
  {
    $http = new FakePrimeearnHttp();
    $http->replies = [['data' => ['id' => 'a1b2c3d4e5', 'tracking_url' => 'https://t.primeearn.com/click/fresh?x=1']]];
    $offer = (object) ['raw_payload' => $this->offer()];
    $url = $this->adapter($http)->resolveClickUrl($this->user(), $offer, ['custom_1' => 7, 'custom_2' => 42, 'custom_3' => 0, 'custom_4' => 123, 'custom_5' => 55]);
    $this->assertSame('https://partners.primeearn.com/TOKEN/api/v1/offers/a1b2c3d4e5', $http->calls[0]['url']);
    $this->assertSame('https://t.primeearn.com/click/fresh?x=1&subid1=7&subid2=42&subid3=0&subid4=123&subid5=55', $url);
    $this->assertNull($this->adapter($http)->resolveClickUrl($this->user(), (object) ['raw_payload' => []], []), 'non-PrimeEarn rows fall back to the template');
  }

  public function test_default_postback_map_is_valid(): void
  {
    $this->assertSame([], PostbackParamMapper::validateMap((new PrimeearnOffersAdapter())->getDefaultPostbackMap()));
  }

  public function test_postback_statuses(): void
  {
    $m = new PostbackParamMapper((new PrimeearnOffersAdapter())->getDefaultPostbackMap());
    $base = ['user' => 'sowpl-42', 'offer_id' => '4821', 'offer_name' => 'Puzzle Quest', 'subid1' => '7', 'reward' => '120'];

    $done = $m->apply($base + ['tx_id' => '93879ba3', 'type' => '7', 'status' => 'COMPLETED', 'payout' => '1.25']);
    $this->assertNull($done->ignoredReason);
    $this->assertFalse($done->isChargeback);
    $this->assertSame(1.25, $done->payout_usd);
    $this->assertSame(120.0, $done->currency_amount);
    $this->assertSame(4821, $done->offer_id);
    $this->assertSame('7', $done->custom_1, 'subid1 carries our device id');

    $this->assertNotNull($m->apply($base + ['tx_id' => 'u-93879ba3', 'type' => '18', 'status' => 'IN_PROGRESS', 'payout' => '0'])->ignoredReason);
    $this->assertNotNull($m->apply($base + ['tx_id' => 'p-93879ba3', 'type' => '11', 'status' => 'PENDING', 'payout' => '0'])->ignoredReason);
    $this->assertNotNull($m->apply($base + ['tx_id' => 'c-93879ba3', 'status' => 'PENDING_RECONCILED', 'payout' => '0'])->ignoredReason);

    foreach (['r-93879ba3', 'R-93879ba3'] as $tid) {
      $rec = $m->apply($base + ['tx_id' => $tid, 'type' => '9', 'status' => 'RECONCILED', 'payout' => '0']);
      $this->assertNull($rec->ignoredReason);
      $this->assertTrue($rec->isChargeback, "$tid reverses the credit");
      $this->assertSame('93879ba3', $rec->originalTransactionId);
    }
  }

  public function test_sha1_full_url_signature(): void
  {
    $raw = ['user' => 'sowpl-42', 'tx_id' => 'abc', 'status' => 'COMPLETED', 'payout' => '1.25'];
    $url = 'https://example.test/wp-json/simpleofferwall/v1/postback/pe1234?' . http_build_query($raw);
    $raw['hash'] = sha1($url . 's3cret');
    $raw['shash'] = 'deprecated';
    $sig = ['type' => 'param_hash', 'param' => 'hash', 'algorithm' => 'sha1', 'payload' => 'full_url', 'exclude' => ['shash'], 'secret_ref' => 'salt'];
    $a = $this->adapter();
    $this->assertTrue($a->verifyPostbackSignature($raw, $sig));
    $this->assertFalse($a->verifyPostbackSignature(['payout' => '9.99'] + $raw, $sig), 'tampered payout fails');
  }

  public function test_platform_detection_and_override(): void
  {
    $a = $this->adapter();
    $this->assertSame('ios', $a->platformFor('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)', null));
    $this->assertSame('web', $a->platformFor('Mozilla/5.0 (Windows NT 10.0; Win64; x64)', null));
  }
}
