<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Network\BitlabsOffersAdapter;
use SimpleOfferwall\Network\BitlabsSurveysAdapter;
use SimpleOfferwall\Network\Dto\OfferListRequest;
use SimpleOfferwall\Network\Dto\SurveyRequest;
use SimpleOfferwall\Network\Parsers\ToroxApiParser;
use SimpleOfferwall\Network\ToroxAdapter;
use SimpleOfferwall\Services\PostbackParamMapper;
use SimpleOfferwall\Support\HttpClient;

if (!function_exists('rest_url')) {
  function rest_url($path = '') { return 'https://example.test/wp-json/' . ltrim((string) $path, '/'); }
}

final class FakeNetworkHttp extends HttpClient
{
  public array $calls = [];

  public function __construct(private array $replies)
  {
  }

  public function get(string $url, array $query = [], array $headers = [], int $timeout = 15): array
  {
    $this->calls[] = ['url' => $url, 'query' => $query, 'headers' => $headers];
    $json = array_shift($this->replies);
    return ['status' => $json === null ? 401 : 200, 'body' => '', 'json' => $json, 'error' => null];
  }
}

/** Torox Publisher API and the BitLabs survey / offer APIs, from the networks' published examples. */
final class ToroxBitlabsTest extends TestCase
{
  protected function tearDown(): void
  {
    unset($_SERVER['REQUEST_URI']);
  }

  private function user(?string $country = 'DE'): object
  {
    return (object) ['id' => 42, 'external_identifier' => 'sowpl-42', 'country_code' => $country];
  }

  private function row(string $hash, array $extra = []): object
  {
    return (object) ['id' => 1, 'code' => 'x', 'provider_hash' => $hash, 'extra_settings' => $extra];
  }

  private function torox(array $replies = [], array $extra = []): array
  {
    $http = new FakeNetworkHttp($replies);
    return [new ToroxAdapter($this->row('tx1234', $extra), ['source_id' => '16444', 'token' => 'TOKEN', 'postback_secret' => 'PSECRET'], $http), $http];
  }

  private function campaign(): array
  {
    return [
      'offerId' => 19661864, 'name' => 'Legend of Mushroom', 'description' => 'Play the game.', 'callToAction' => 'Complete all events.',
      'os' => 'mobile', 'geos' => 'US, de', 'packageId' => 'id6475333787', 'image' => 'https://static.example/i.jpg', 'payout' => 144.01,
      'amount' => 864060, 'payoutType' => 'CPI', 'verticalNames' => 'Gaming - RPG',
      'events' => [['orderId' => 2, 'eventName' => 'Reach level 5', 'payout' => 1], ['orderId' => 1, 'eventName' => 'Open the game', 'payout' => 0.01]],
    ];
  }

  public static function adapters(): array
  {
    return [[new ToroxAdapter()], [new BitlabsOffersAdapter()], [new BitlabsSurveysAdapter()]];
  }

  #[DataProvider('adapters')]
  public function test_default_map_and_sample($adapter): void
  {
    $map = $adapter->getDefaultPostbackMap();
    $this->assertSame([], PostbackParamMapper::validateMap($map));
    $this->assertNotSame([], $adapter->getDefaultWhitelistIps());
    $n = (new PostbackParamMapper($map))->apply($adapter->getSamplePostback());
    $this->assertSame('sowpl-1', $n->external_identifier);
    $this->assertGreaterThan(0, $n->payout_usd);
    $this->assertGreaterThan(0, $n->offer_id);
    $this->assertFalse($n->isChargeback);
    $this->assertNull($n->ignoredReason);
    $this->assertNull($n->unmappedChargebackValue);
  }

  public function test_torox_parser(): void
  {
    $row = (new ToroxApiParser())->parseOffer($this->campaign(), 16444);
    $this->assertSame(19661864, $row['network_offer_id']);
    $this->assertSame(['ios', 'android'], $row['platforms']);
    $this->assertSame(['US', 'DE'], $row['countries']);
    $this->assertSame(144.01, $row['payout_usd']);
    $this->assertSame(864060.0, $row['currency_amount']);
    $this->assertSame([['name' => 'Open the game'], ['name' => 'Reach level 5']], $row['tasks'], 'ordered, without publisher payouts');
    $all = (new ToroxApiParser())->parseOffer(['geos' => 'AA', 'os' => 'web'] + $this->campaign(), 1);
    $this->assertSame([], $all['countries'], 'AA = every country');
    $this->assertSame(['desktop'], $all['platforms'], 'Torox "web" is desktop only');
  }

  public function test_torox_catalog_never_treats_an_empty_answer_as_no_offers(): void
  {
    [$a, $http] = $this->torox([[$this->campaign()], []], ['geo_filter' => 'us, de']);
    $this->assertCount(1, $a->fetchOfferCatalog());
    $this->assertSame(['source_id' => '16444', 'token' => 'TOKEN', 'goals' => 'all', 'geo' => 'US,DE'], $http->calls[0]['query']);
    $this->expectException(RuntimeException::class);
    $a->fetchOfferCatalog();
  }

  public function test_torox_click_url(): void
  {
    $offer = (object) ['network_offer_id' => 19661864];
    $custom = ['custom_1' => 7, 'custom_2' => 42, 'custom_5' => 55];
    [$a, $http] = $this->torox([['ok' => true, 'clickUrl' => 'https://torox.io/click?xvs=S'], ['ok' => false, 'error' => 'Offer is not available']]);
    $this->assertSame('https://torox.io/click?xvs=S&subid1=7&subid2=55&subid3=42', $a->resolveClickUrl($this->user(), $offer, $custom));
    $this->assertSame('DE', $http->calls[0]['query']['geo']);
    $this->assertSame('sowpl-42', $http->calls[0]['query']['uid']);
    $this->expectExceptionMessage('Offer is not available');
    $a->resolveClickUrl($this->user(), $offer, $custom);
  }

  public function test_torox_signed_redirect(): void
  {
    [$a] = $this->torox();
    parse_str((string) parse_url($a->signedRedirectUrl('19661864', 'sowpl-42', 1758500000, ['subid1' => 7]), PHP_URL_QUERY), $q);
    $this->assertSame(hash_hmac('sha256', '16444|19661864|sowpl-42|1758500000', 'TOKEN'), $q['sig']);
    $this->assertSame('7', $q['subid1']);
    $this->assertArrayNotHasKey('token', $q);
  }

  public function test_torox_signature_and_reversal(): void
  {
    [$a] = $this->torox();
    $map = $a->getDefaultPostbackMap();
    $raw = ['id' => 'C1', 'oid' => '19661864', 'user_id' => 'sowpl-42', 'amount' => '60', 'payout' => '0.6', 'sig' => md5('19661864-sowpl-42-PSECRET')];
    $this->assertTrue($a->verifyPostbackSignature($raw, $map['signature'], $map['fields']));
    $this->assertFalse($a->verifyPostbackSignature(['user_id' => 'sowpl-43'] + $raw, $map['signature'], $map['fields']));
    $n = (new PostbackParamMapper($map))->apply(['id' => 'C2', 'amount' => '-60', 'payout' => '-0.6'] + $raw);
    $this->assertTrue($n->isChargeback);
    $this->assertTrue($n->matchOriginal);
    $this->assertNull($n->originalTransactionId);
  }

  public function test_bitlabs_documented_hash_algorithm_over_the_raw_query(): void
  {
    $a = new BitlabsOffersAdapter($this->row('bl1234'), ['app_secret' => 'S3CR3T']);
    $sig = $a->getDefaultPostbackMap()['signature'];
    // %20 and lower-case escapes: http_build_query() would write these differently
    $query = 'uid=sowpl-42&tx=o1&offer_name=Puzzle%20Quest%3a+go&usd=1.20';
    $hash = hash_hmac('sha1', 'https://example.test/wp-json/simpleofferwall/v1/postback/bl1234?' . $query, 'S3CR3T');
    $_SERVER['REQUEST_URI'] = '/wp-json/simpleofferwall/v1/postback/bl1234?' . $query . '&hash=' . $hash;
    parse_str($query . '&hash=' . $hash, $raw);
    $this->assertTrue($a->verifyPostbackSignature($raw, $sig));
    $this->assertFalse($a->verifyPostbackSignature($raw + ['offer_state' => 'COMPLETED'], $sig), 'parameters outside the signed query are refused');
    $_SERVER['REQUEST_URI'] = str_replace('usd=1.20', 'usd=9.20', $_SERVER['REQUEST_URI']);
    $this->assertFalse($a->verifyPostbackSignature(['usd' => '9.20'] + $raw, $sig), 'tampered payout fails');
  }

  public function test_bitlabs_offer_states(): void
  {
    $m = new PostbackParamMapper((new BitlabsOffersAdapter())->getDefaultPostbackMap());
    $base = ['uid' => 'sowpl-42', 'tx' => 'o1', 'usd' => '1.2', 'val' => '120', 'offer_id' => '698523'];
    $this->assertNotNull($m->apply($base + ['type' => 'COMPLETE', 'offer_state' => 'PENDING'])->ignoredReason);
    $this->assertFalse($m->apply($base + ['type' => 'COMPLETE', 'offer_state' => 'COMPLETED'])->isChargeback);
    $same = $m->apply($base + ['offer_state' => 'RECONCILED', 'ref' => '']);
    $this->assertTrue($same->isChargeback);
    $this->assertSame('o1', $same->originalTransactionId, 'stateful callbacks keep the TX');
    $ref = $m->apply(['tx' => 'or1', 'type' => 'RECONCILIATION', 'offer_state' => 'NONE', 'ref' => 'o1'] + $base);
    $this->assertTrue($ref->isChargeback);
    $this->assertSame('o1', $ref->originalTransactionId, 'stateless reconciliations name the original in REF');
  }

  public function test_bitlabs_offers_list_and_click(): void
  {
    $offer = [
      'id' => 698523, 'anchor' => 'Earn Money', 'click_url' => 'https://bitlabs.link/vc/users/458/offers/698523?x=1', 'support_url' => 'https://s.example/u458', 'total_points' => '1,870', 'is_game' => false,
      'categories' => ['CPA'], 'events' => [['name' => 'Sign up', 'payout' => '3', 'status' => 'completed'], ['name' => 'Return', 'payout' => '12']],
    ];
    $http = new FakeNetworkHttp([['data' => ['offers' => [$offer]]], ['data' => ['offers' => [$offer]]], ['data' => ['offers' => [$offer], 'started_offers' => [['id' => 698523, 'continue_url' => 'https://bitlabs.link/go']]]], ['data' => ['offers' => []]]]);
    $a = new BitlabsOffersAdapter($this->row('bl1234'), ['api_token' => 'TOK', 'app_secret' => 'S'], $http);
    [$row] = $a->getOfferList($this->user(), new OfferListRequest('203.0.113.9', 'UA/1'));
    $this->assertSame('TOK', $http->calls[0]['headers']['X-Api-Token']);
    $this->assertSame('sowpl-42', $http->calls[0]['headers']['X-User-Id']);
    $this->assertSame(15.0, $row['payout_usd']);
    $this->assertSame(1870.0, $row['payout']);
    $this->assertStringNotContainsString('458', json_encode($row), 'nothing personal is saved in the shared offer row');

    $saved = (object) ['network_offer_id' => 698523];
    $this->assertSame($offer['click_url'] . '&s4=custom_1%3D7', $a->resolveClickUrl($this->user(), $saved, ['custom_1' => 7]));
    $this->assertSame('698523', $http->calls[1]['query']['offer_ids']);
    $this->assertSame('https://bitlabs.link/go', $a->resolveClickUrl($this->user(), $saved, ['custom_1' => 7]));
    $this->expectException(RuntimeException::class);
    $a->resolveClickUrl($this->user(), $saved, []);
  }

  public function test_bitlabs_surveys(): void
  {
    $uuid = 'b722f121-484b-4182-832c-849fa5e86cfc';
    $survey = ['id' => $uuid, 'click_url' => 'https://api.bitlabs.ai/v2/client/clicks?i=1', 'cpi' => '1.72', 'value' => '1,172', 'loi' => 7, 'cr' => 0.42, 'rating' => 5, 'category' => ['name' => 'General', 'icon_url' => 'https://static.bitlabs.ai/o.svg']];
    $http = new FakeNetworkHttp([['data' => ['surveys' => [$survey]]], ['data' => ['restriction_reason' => ['x' => 1]]], null]);
    $a = new BitlabsSurveysAdapter($this->row('bl1234'), ['api_token' => 'TOK'], $http);
    $req = new SurveyRequest(0, 'sowpl-42', '203.0.113.9', 'UA/1', deviceId: 7);
    $s = $a->getSurveyList($req)->surveys[0];
    $this->assertEqualsWithDelta(172.0, $s['cpi'], 0.001, 'USD × coin rate');
    $this->assertSame('https://api.bitlabs.ai/v2/client/clicks?i=1&tags=custom_1%3D7', $s['url']);
    $n = (new PostbackParamMapper($a->getDefaultPostbackMap()))->apply(['uid' => 'sowpl-42', 'tx' => '1', 'usd' => '1.72', 'type' => 'COMPLETE', 'survey_id' => $uuid]);
    $this->assertSame($s['id'], $n->offer_id, 'the postback maps to the same numeric survey id as the card');
    $this->assertNull($a->getSurveyList($req)->error, 'a restriction is an empty list, not an error');
    $this->assertNotNull($a->getSurveyList($req)->error, 'HTTP 401 is an error');

    $coins = new BitlabsSurveysAdapter($this->row('bl1234', ['reward_mode' => 'currency']), []);
    $this->assertSame(1172.0, $coins->normalize($survey)['cpi']);
  }
}
