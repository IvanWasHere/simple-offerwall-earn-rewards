<?php

use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Network\AyetstudiosOfferwallAdapter;
use SimpleOfferwall\Network\Dto\OfferListRequest;
use SimpleOfferwall\Services\OfferService;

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

  public function test_saved_links_carry_a_placeholder_not_the_user(): void
  {
    $url = 'https://www.ayetstudios.com/s2s/go/abc/61?external_identifier=sowpl-42&x=1';
    $this->assertSame('https://www.ayetstudios.com/s2s/go/abc/61?external_identifier={external_identifier}&x=1', OfferService::neutralizeLink($url, 'sowpl-42'));
  }
}
