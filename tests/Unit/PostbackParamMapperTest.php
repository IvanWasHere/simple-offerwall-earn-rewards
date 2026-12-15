<?php

use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Network\AyetstudiosDefaults;
use SimpleOfferwall\Network\TimewallAdapter;
use SimpleOfferwall\Services\PostbackParamMapper;

final class PostbackParamMapperTest extends TestCase
{
  /** Appendix C.1 */
  private function c1(): array
  {
    parse_str('transaction_id=ayt_5f8a3c2b9d&external_identifier=sowpl-4287&user_id=900112&placement_identifier=offerwall_main&adslot_id=17330&sub_id=PL-1&ip=203.0.113.44&offer_id=6232459&offer_name=Technology%20survey%20Q4&store_id=&device_uuid=8a1c2d3e4f5e6d7c8b9a0f1e2d3c4b5a&device_make=Google&device_model=Pixel%207&advertising_id=38400000-8cf0-11bd-b23e-10b96e40000d&is_chargeback=0&callback_type=survey&callback_ts=1734249600&click_date=2026-12-14%2010:32:11&payout_usd=1.34&currency_amount=32.21&currency_identifier=Coins&currency_conversion_rate=24.04&custom_1=4287-dev-12&custom_2=', $q);
    return $q;
  }

  public function test_ayet_identity_map_conversion(): void
  {
    $n = (new PostbackParamMapper(AyetstudiosDefaults::postbackMap()))->apply($this->c1());
    $this->assertSame('ayt_5f8a3c2b9d', $n->network_transaction_id);
    $this->assertSame('sowpl-4287', $n->external_identifier);
    $this->assertSame(1.34, $n->payout_usd);
    $this->assertSame(32.21, $n->currency_amount);
    $this->assertSame(6232459, $n->offer_id);
    $this->assertSame(17330, $n->adslot_id);
    $this->assertSame('Technology survey Q4', $n->offer_name);
    $this->assertSame('survey', $n->callback_type);
    $this->assertSame(1734249600, $n->callback_ts);
    $this->assertSame('Pixel 7', $n->device_model);
    $this->assertSame('4287-dev-12', $n->custom_1);
    $this->assertNull($n->custom_2, 'empty optional params become null');
    $this->assertFalse($n->isChargeback);
  }

  public function test_ayet_chargeback_strips_prefix_for_lookup_only(): void
  {
    parse_str('transaction_id=r-ayt_5f8a3c2b9d&external_identifier=sowpl-4287&adslot_id=17330&offer_id=6232459&is_chargeback=1&chargeback_reason=quality_disqualification&chargeback_date=2026-12-15%2008:14:00&payout_usd=-1.34&currency_amount=-32.21&callback_type=chargeback&callback_ts=1734336000', $raw);
    $n = (new PostbackParamMapper(AyetstudiosDefaults::postbackMap()))->apply($raw);
    $this->assertTrue($n->isChargeback);
    $this->assertSame('r-ayt_5f8a3c2b9d', $n->network_transaction_id);
    $this->assertSame('ayt_5f8a3c2b9d', $n->originalTransactionId);
    $this->assertSame('quality_disqualification', $n->chargeback_reason);
    $this->assertSame('2026-12-15 08:14:00', $n->chargeback_date);
    $this->assertSame(-1.34, $n->payout_usd);
  }

  public function test_value_map_chargeback(): void
  {
    $map = (new TimewallAdapter())->getDefaultPostbackMap();
    $m = new PostbackParamMapper($map);
    $base = ['transactionID' => 'tw1', 'userID' => 'sowpl-1', 'revenue' => '0.5', 'currencyAmount' => '50'];
    $this->assertTrue($m->apply($base + ['type' => 'chargeback'])->isChargeback);
    $conv = $m->apply($base + ['type' => 'conversion']);
    $this->assertFalse($conv->isChargeback);
    $this->assertNull($conv->unmappedChargebackValue);
    $odd = $m->apply($base + ['type' => 'weird']);
    $this->assertFalse($odd->isChargeback);
    $this->assertSame('weird', $odd->unmappedChargebackValue, 'unmapped value is flagged for manual review');
    $this->assertSame('tw1', $m->apply($base + ['type' => 'chargeback'])->originalTransactionId);
  }

  public function test_post_json_dot_paths_and_defaults(): void
  {
    $map = [
      'transport' => 'post_json',
      'fields' => [
        'network_transaction_id' => ['json' => 'txid'],
        'external_identifier' => ['json' => 'uid'],
        'payout_usd' => ['json' => 'reward', 'cast' => 'float'],
        'offer_id' => ['json' => 'offer.id', 'cast' => 'int', 'optional' => true],
        'offer_name' => ['json' => 'offer.name', 'optional' => true],
        'callback_type' => ['json' => 'kind', 'default' => 'conversion'],
      ],
      'chargeback' => ['mode' => 'value_map', 'field' => 'status', 'value_map' => ['reversed' => true, 'completed' => false]],
      'signature' => ['type' => 'none'],
    ];
    $m = new PostbackParamMapper($map);
    $n = $m->apply(['txid' => 'x1', 'uid' => 'sowpl-9', 'reward' => '0.42', 'status' => 'completed', 'offer' => ['id' => '77', 'name' => 'Game']]);
    $this->assertSame(77, $n->offer_id);
    $this->assertSame('Game', $n->offer_name);
    $this->assertSame(0.42, $n->payout_usd);
    $this->assertSame('conversion', $n->callback_type);
    $missing = $m->apply(['txid' => 'x2', 'uid' => 'sowpl-9', 'reward' => '1', 'status' => 'reversed']);
    $this->assertNull($missing->offer_id);
    $this->assertTrue($missing->isChargeback);
  }

  public function test_map_validation(): void
  {
    $this->assertSame([], PostbackParamMapper::validateMap(AyetstudiosDefaults::postbackMap()));
    $bad = AyetstudiosDefaults::postbackMap();
    unset($bad['fields']['external_identifier']);
    $bad['fields']['bogus_field'] = 'x';
    $errors = PostbackParamMapper::validateMap($bad);
    $this->assertContains("required field 'external_identifier' is not mapped", $errors);
    $this->assertContains("unknown canonical field 'bogus_field'", $errors);
    $this->assertNotEmpty(PostbackParamMapper::validateMap(['transport' => 'ftp', 'fields' => []]));
    $this->assertNotEmpty(PostbackParamMapper::validateMap('nope'));
  }

  public function test_signature_verification(): void
  {
    $a = new TimewallAdapter(null, ['secret' => 's3cret']);
    $map = $a->getDefaultPostbackMap();
    $raw = ['transactionID' => 'tw1', 'userID' => 'sowpl-1', 'revenue' => '0.5', 'currencyAmount' => '50', 'type' => 'conversion'];
    $raw['hash'] = hash_hmac('sha256', 'tw1sowpl-10.550', 's3cret');
    $this->assertTrue($a->verifyPostbackSignature($raw, $map['signature'], $map['fields']));
    $raw['revenue'] = '5.0';
    $this->assertFalse($a->verifyPostbackSignature($raw, $map['signature'], $map['fields']));
    // none → always true
    $this->assertTrue($a->verifyPostbackSignature([], ['type' => 'none']));
  }
}
