<?php

use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Services\CampaignStatsService;
use SimpleOfferwall\Services\RewardCalculator;
use SimpleOfferwall\Services\ShoutboxService;
use SimpleOfferwall\Services\StatsService;
use SimpleOfferwall\Support\DeviceDetector;
use SimpleOfferwall\Support\ExternalIdentifier;

final class StatsAndMiscTest extends TestCase
{
  public function test_period_windows(): void
  {
    $this->assertSame(['2026-12-14', '2026-12-14', '2026-12-13', '2026-12-13'], StatsService::periodWindows('today', '2026-12-14'));
    $this->assertSame(['2026-12-13', '2026-12-13', '2026-12-12', '2026-12-12'], StatsService::periodWindows('yesterday', '2026-12-14'));
    $this->assertSame(['2026-12-08', '2026-12-14', '2026-12-01', '2026-12-07'], StatsService::periodWindows('7d', '2026-12-14'));
    $this->assertSame(['2026-11-15', '2026-12-14', '2026-10-16', '2026-11-14'], StatsService::periodWindows('30d', '2026-12-14'));
  }

  public function test_compare_rule(): void
  {
    $this->assertSame(['delta_pct' => 12.5, 'direction' => 'more'], StatsService::compare(45, 40));
    $this->assertSame(['delta_pct' => -25.0, 'direction' => 'less'], StatsService::compare(30, 40));
    $this->assertSame(['delta_pct' => 0.0, 'direction' => 'same'], StatsService::compare(0, 0));
    $this->assertSame(['delta_pct' => null, 'direction' => 'more'], StatsService::compare(3, 0));
    $this->assertSame('same', StatsService::compare(100000, 100001)['direction'], '|delta| < 0.05% is same');
  }

  public function test_zero_fill(): void
  {
    $s = StatsService::zeroFill(['2026-12-02' => 5], '2026-12-01', '2026-12-03');
    $this->assertSame([0.0, 5.0, 0.0], array_column($s, 'value'));
  }

  public function test_indicator_tertiles(): void
  {
    $hist = range(1, 30); // p33 ≈ 10.67, p66 ≈ 20.33
    $this->assertSame('high', CampaignStatsService::indicator(25, $hist)['indicator']);
    $this->assertSame('medium', CampaignStatsService::indicator(15, $hist)['indicator']);
    $this->assertSame('low', CampaignStatsService::indicator(2, $hist)['indicator']);
    $this->assertNull(CampaignStatsService::indicator(5, range(1, 9))['indicator'], 'fewer than 10 data days');
    $this->assertNull(CampaignStatsService::indicator(5, array_fill(0, 30, 0))['indicator'], 'flat zeros');
    $r = CampaignStatsService::indicator(25, $hist);
    $this->assertEqualsWithDelta(10.67, $r['p33'], 0.01);
    $this->assertEqualsWithDelta(20.33, $r['p66'], 0.01);
  }

  public function test_reward_calculator(): void
  {
    $this->assertSame(0.94, RewardCalculator::compute(1.34, 70)); // Appendix C.1
    $this->assertSame(0.0, RewardCalculator::compute(-1, 70));
    $this->assertSame(60.0, RewardCalculator::sharePct((object) ['reward_share_pct' => '60.00'], 70));
    $this->assertSame(70.0, RewardCalculator::sharePct((object) ['reward_share_pct' => null], 70));
  }

  public function test_shoutbox_eligibility_boundaries(): void
  {
    $now = strtotime('2026-12-14 12:00:00');
    $u = fn(string $created, float $earned, ?string $muted = null, string $status = 'active') => (object) ['created_at' => $created, 'lifetime_earned' => $earned, 'shoutbox_muted_until' => $muted, 'status' => $status];
    $this->assertTrue(ShoutboxService::eligibility($u('2026-12-07 12:00:00', 5.00), 7, 5.0, $now)['ok'], 'exactly at both thresholds passes');
    $e = ShoutboxService::eligibility($u('2026-12-11 12:00:00', 3.80), 7, 5.0, $now);
    $this->assertFalse($e['ok']);
    $this->assertSame(4, $e['days_left']);
    $this->assertSame(1.2, $e['earned_left']);
    $m = ShoutboxService::eligibility($u('2026-01-01 00:00:00', 50, '2026-12-20 00:00:00'), 7, 5.0, $now);
    $this->assertSame('muted', $m['reason']);
    $this->assertSame('2026-12-20 00:00:00', $m['muted_until']);
    $this->assertSame('banned', ShoutboxService::eligibility($u('2026-01-01 00:00:00', 50, null, 'banned'), 7, 5.0, $now)['reason']);
  }

  public function test_shoutbox_filter(): void
  {
    $this->assertSame('hi [link removed] there', ShoutboxService::filter('  hi   https://spam.example/x there ', true, []));
    $this->assertSame('you xxx bot', ShoutboxService::filter('you darn bot', false, ['darn']));
    $this->assertSame('xxx and xxx!', ShoutboxService::filter('Darn and DARN!', false, ['darn']), 'case-insensitive, every occurrence');
    $this->assertSame('darnation stays', ShoutboxService::filter('darnation stays', false, ['darn']), 'whole words only');
    $this->assertSame('so xxx today', ShoutboxService::filter('so bad word today', false, ['bad word']), 'phrases');
    $this->assertSame('xxx ok', ShoutboxService::filter('čorba ok', false, ['čorba']), 'Unicode words');
    $this->assertSame('bold', ShoutboxService::filter('<b>bold</b>', false, []));
  }

  public function test_mask_email_and_avatar(): void
  {
    $this->assertSame('jo***n@gmail.com', Users::maskEmail('johnson@gmail.com'));
    $this->assertSame('a***@x.io', Users::maskEmail('ab@x.io'));
    $this->assertSame(Users::avatarColor(42), Users::avatarColor(42));
    $this->assertMatchesRegularExpression('/^hsl\(\d+, 65%, 50%\)$/', Users::avatarColor(7));
  }

  public function test_external_identifier(): void
  {
    $this->assertSame('sowpl-4287', ExternalIdentifier::forUserId(4287, 'sowpl'));
    $this->assertSame(4287, ExternalIdentifier::parse('sowpl-4287', 'sowpl'));
    $this->assertNull(ExternalIdentifier::parse('other-4287', 'sowpl'));
    $this->assertNull(ExternalIdentifier::parse('sowpl-12a', 'sowpl'));
    $this->assertNull(ExternalIdentifier::parse('sowpl-', 'sowpl'));
    $this->assertTrue(ExternalIdentifier::isValidPrefix('ab12C'));
    $this->assertFalse(ExternalIdentifier::isValidPrefix('ab-12'));
  }

  public function test_device_detector(): void
  {
    $android = 'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36';
    $ipad = 'Mozilla/5.0 (iPad; CPU OS 16_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.5 Mobile/15E148 Safari/604.1';
    $this->assertSame('android_phone', DeviceDetector::ayetTargeting($android));
    $this->assertSame('ios_tablet', DeviceDetector::ayetTargeting($ipad));
    $this->assertSame('desktop', DeviceDetector::ayetTargeting('Mozilla/5.0 (Windows NT 10.0; Win64; x64)'));
    $this->assertSame('13', DeviceDetector::osVersion($android));
    $this->assertSame('16.5', DeviceDetector::osVersion($ipad));
    $this->assertSame(['name' => 'chrome', 'version' => '120.0.0.0'], DeviceDetector::browser($android));
    $this->assertTrue(DeviceDetector::versionInRange('13', '8.0', null));
    $this->assertFalse(DeviceDetector::versionInRange('7.1', '8.0', null));
  }

  public function test_country_codes_of_ip_lookups(): void
  {
    $c = fn($v) => \SimpleOfferwall\Support\IpReputation::validCountry($v);
    $this->assertSame(['DE', 'GB', null, null, null, null], array_map($c, ['de', ' GB ', 'XX', 'T1', '', null]));
  }
}
