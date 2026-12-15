<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Network\AdgateAdapter;
use SimpleOfferwall\Network\LootablyAdapter;
use SimpleOfferwall\Network\RevuAdapter;
use SimpleOfferwall\Services\PostbackParamMapper;

/** Offerwall presets built from the networks' published postback docs. */
final class WallPresetsTest extends TestCase
{
  public static function presets(): array
  {
    return [[new LootablyAdapter()], [new AdgateAdapter()], [new RevuAdapter()]];
  }

  #[DataProvider('presets')]
  public function test_preset_is_a_wall_with_a_valid_map_and_security($adapter): void
  {
    $this->assertTrue($adapter->isWall());
    $map = $adapter->getDefaultPostbackMap();
    $this->assertSame([], PostbackParamMapper::validateMap($map));
    // the postback endpoint refuses networks without an IP whitelist AND without a signature
    $this->assertTrue($adapter->getDefaultWhitelistIps() !== [] || ($map['signature']['type'] ?? 'none') !== 'none');
    $sample = (new PostbackParamMapper($map))->apply($adapter->getSamplePostback());
    $this->assertNotSame('', (string) $sample->network_transaction_id);
    $this->assertSame('sowpl-1', $sample->external_identifier);
    $this->assertGreaterThan(0, $sample->payout_usd);
    $this->assertFalse($sample->isChargeback);
    $this->assertNull($sample->ignoredReason);
  }

  public function test_lootably_documented_sha256_signature(): void
  {
    $a = new LootablyAdapter((object) ['provider_hash' => 'lt0001', 'extra_settings' => []], ['app_id' => 'ckhif', 'secret' => 'S3CR3T']);
    $raw = ['userID' => 'sowpl-42', 'transactionID' => 'tx1', 'revenue' => '0.5000', 'currencyReward' => '100.00', 'status' => '1', 'ip' => '203.0.113.9'];
    // documented: sha256(userID + ip + revenue + currencyReward + secret)
    $raw['hash'] = hash('sha256', 'sowpl-42' . '203.0.113.9' . '0.5000' . '100.00' . 'S3CR3T');
    $map = $a->getDefaultPostbackMap();
    $this->assertTrue($a->verifyPostbackSignature($raw, $map['signature'], $map['fields']));
    $this->assertFalse($a->verifyPostbackSignature(['revenue' => '9.0000'] + $raw, $map['signature'], $map['fields']), 'tampered revenue fails');
    $this->assertSame('1', $map['ack']['body'], 'Lootably expects the body "1"');
  }

  public function test_lootably_chargeback_status_zero(): void
  {
    $m = new PostbackParamMapper((new LootablyAdapter())->getDefaultPostbackMap());
    $n = $m->apply(['userID' => 'sowpl-42', 'transactionID' => 'tx1', 'revenue' => '0.5', 'currencyReward' => '50', 'status' => '0']);
    $this->assertTrue($n->isChargeback);
    $this->assertSame('tx1', $n->originalTransactionId);
  }

  public function test_adgate_states(): void
  {
    $m = new PostbackParamMapper((new AdgateAdapter())->getDefaultPostbackMap());
    $base = ['conversion_id' => 'c1', 'user_id' => 'sowpl-42', 'payout' => '0.75', 'points' => '75'];
    $approved = $m->apply($base + ['state' => 'approved']);
    $this->assertFalse($approved->isChargeback);
    $this->assertNull($approved->ignoredReason);
    $this->assertNotNull($m->apply($base + ['state' => 'pending'])->ignoredReason, 'pending is held by AdGate: acknowledge only');
    $rejected = $m->apply($base + ['state' => 'rejected']);
    $this->assertTrue($rejected->isChargeback);
    $this->assertSame('c1', $rejected->originalTransactionId);
    $this->assertContains('52.42.57.125', (new AdgateAdapter())->getDefaultWhitelistIps());
  }

  public function test_revu_status_and_negative_reversal(): void
  {
    $m = new PostbackParamMapper((new RevuAdapter())->getDefaultPostbackMap());
    $base = ['actionid' => 'a1', 'uid' => 'sowpl-42', 'campaign' => '98765', 'name' => 'Puzzle Quest'];
    $done = $m->apply($base + ['status' => '1', 'rate' => '1.20', 'currency' => '120']);
    $this->assertFalse($done->isChargeback);
    $this->assertSame(1.2, $done->payout_usd);
    $this->assertSame(98765, $done->offer_id);
    $rev = $m->apply($base + ['status' => '2', 'rate' => '-1.20', 'currency' => '-120']);
    $this->assertTrue($rev->isChargeback);
    $this->assertSame('a1', $rev->originalTransactionId);
  }

  public function test_wall_urls_use_the_external_identifier(): void
  {
    $u = (object) ['id' => 42];
    $this->assertSame('https://wall.lootably.com/?placementID=P1&sid=sowpl-42', (new LootablyAdapter((object) ['extra_settings' => []], ['app_id' => 'P1']))->buildOfferwallUrl($u));
    $this->assertSame('https://wall.adgaterewards.com/na-crw/sowpl-42', (new AdgateAdapter((object) ['extra_settings' => []], ['app_id' => 'na-crw']))->buildOfferwallUrl($u));
    $this->assertSame('https://wall.revenueuniverse.com/307/offers/sowpl-42', (new RevuAdapter((object) ['extra_settings' => []], ['app_id' => '307']))->buildOfferwallUrl($u));
  }
}
