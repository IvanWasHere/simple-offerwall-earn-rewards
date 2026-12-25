<?php

use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Network\AyetstudiosOfferwallAdapter;
use SimpleOfferwall\Network\Dto\OfferListRequest;
use SimpleOfferwall\Services\UserOfferService;

final class OfferwallApiTest extends TestCase
{
  public function test_request_params_follow_ayet_offerwall_api(): void
  {
    $GLOBALS['ow_earn_reward_test_options']['simpleofferwall_settings'] = ['external_identifier_prefix' => 'sowpl'];
    \SimpleOfferwall\Support\Settings::flush();
    $a = new AyetstudiosOfferwallAdapter((object) ['extra_settings' => ['offer_sorting' => 'ecpm', 'include_cpe' => true]], ['adslot_id' => '1234']);
    $ua = 'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36';
    $p = $a->buildOfferParams((object) ['id' => 42], new OfferListRequest('203.0.113.9', $ua, 'de,en', '{"model":"Pixel 7"}', null, 'payout', 20));
    $this->assertSame('sowpl-42', $p['external_identifier']);
    $this->assertSame('android', $p['os']);
    $this->assertSame('13', $p['os_version']);
    $this->assertSame('chrome', $p['browser']);
    $this->assertSame('Pixel 7', $p['device_model']);
    $this->assertSame('payout', $p['offer_sorting'], 'the user-chosen sort wins over the default');
    $this->assertSame('true', $p['include_cpe']);
    $this->assertSame('203.0.113.9', $p['ip']);
    $this->assertSame('de,en', $p['language']);
    $this->assertArrayNotHasKey('apiKey', $p);
    $local = $a->buildOfferParams((object) ['id' => 42], new OfferListRequest('127.0.0.1', $ua, '', null, null, 'unknown', 20));
    $this->assertArrayNotHasKey('ip', $local, 'private IPs are not forwarded');
    $this->assertSame('ecpm', $local['offer_sorting'], 'falls back to the configured default');
  }

  /** An ayeT offer as returned for a user who has finished its first task. */
  private function offerOf(string $token, bool $done): array
  {
    $task = ['name' => 'Reach level 5', 'uuid' => 'u-1', 'payout' => $done ? 20 : 10, 'currency' => 'Points', 'completed' => $done, 'percentage' => $done ? 100 : 0, 'status' => $done ? 'completed' : 'available', 'remaining_time' => $done ? 60 : null];
    return (new \SimpleOfferwall\Network\Parsers\AyetstudiosOfferwallApiParser())->parseOffer([
      'id' => 7, 'name' => 'Game', 'payout' => 10, 'offer_status' => $done ? 'started' : 'new', 'offer_status_days_left' => $done ? 3 : null,
      'tracking_link' => "https://www.ayetstudios.com/s2s/go/7/{$token}?pub_id=P", 'impression_url' => "https://ayet.io/i?u={$token}", 'support_url' => "https://ayet.io/s?u={$token}",
      'cpe_instructions' => [$task], 'cpe_progressbar_percentage' => $done ? '100' : '0',
    ], 1)->toArray();
  }

  public function test_the_shared_offer_is_the_same_whoever_loaded_it(): void
  {
    $a = UserOfferService::shared($this->offerOf('USER-A', true));
    $this->assertStringNotContainsString('USER-A', json_encode($a), 'no personal link anywhere, raw payload included');
    $this->assertSame('active', $a['offer_status'], "one user's status must not close the offer for others");
    $this->assertFalse($a['cpe_instructions'][0]['completed']);
    $this->assertSame('available', $a['raw_payload']['cpe_instructions'][0]['status']);
    $this->assertSame('Reach level 5', $a['cpe_instructions'][0]['name']);
  }

  public function test_each_user_sees_their_own_progress(): void
  {
    $shared = UserOfferService::shared($this->offerOf('USER-B', false));
    $own = fn(array $row) => (object) ['details' => json_decode(json_encode(UserOfferService::personal($row)), true)];
    $forA = UserOfferService::overlay($shared, $own($this->offerOf('USER-A', true)));
    $forB = UserOfferService::overlay($shared, $own($this->offerOf('USER-B', false)));
    $this->assertTrue($forA['cpe_instructions'][0]['completed']);
    $this->assertSame(20, $forA['cpe_instructions'][0]['payout']);
    $this->assertFalse($forB['cpe_instructions'][0]['completed']);
    $this->assertSame('active', $forA['offer_status'], 'the shared status (e.g. archived) stays in charge');
    $this->assertSame($shared, UserOfferService::overlay($shared, null));
  }
}
