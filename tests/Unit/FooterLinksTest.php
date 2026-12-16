<?php

use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Support\Settings;

final class FooterLinksTest extends TestCase
{
  public function test_keeps_valid_links_and_normalises_them(): void
  {
    $out = Settings::sanitizeFooterLinks([
      ['label' => ' Terms of Service ', 'url' => '/terms', 'new_tab' => false],
      ['label' => 'Privacy', 'url' => 'https://example.com/privacy', 'new_tab' => '1'],
      ['label' => 'Email us', 'url' => 'mailto:help@example.com'],
      ['label' => 'Call', 'url' => 'tel:+123456'],
    ]);
    $this->assertSame([
      ['label' => 'Terms of Service', 'url' => '/terms', 'new_tab' => false],
      ['label' => 'Privacy', 'url' => 'https://example.com/privacy', 'new_tab' => true],
      ['label' => 'Email us', 'url' => 'mailto:help@example.com', 'new_tab' => false],
      ['label' => 'Call', 'url' => 'tel:+123456', 'new_tab' => false],
    ], $out);
  }

  public function test_drops_unsafe_or_incomplete_rows(): void
  {
    $out = Settings::sanitizeFooterLinks([
      ['label' => 'XSS', 'url' => 'javascript:alert(1)'],
      ['label' => 'Data', 'url' => 'data:text/html,hi'],
      ['label' => 'Protocol-relative', 'url' => '//evil.example'],
      ['label' => 'Backslash', 'url' => '/\\evil.example'],
      ['label' => 'Quote', 'url' => '/a"onmouseover=x'],
      ['label' => 'No scheme', 'url' => 'example.com'],
      ['label' => '', 'url' => '/terms'],
      ['label' => 'No url', 'url' => ''],
      'not an array',
    ]);
    $this->assertSame([], $out);
    $this->assertSame([], Settings::sanitizeFooterLinks('nope'));
  }

  public function test_strips_tags_and_caps_length_and_count(): void
  {
    $out = Settings::sanitizeFooterLinks([['label' => '<b>Bold</b> ' . str_repeat('x', 100), 'url' => '/a']]);
    $this->assertSame(60, mb_strlen($out[0]['label']));
    $this->assertStringStartsWith('Bold x', $out[0]['label']);

    $many = array_fill(0, 30, ['label' => 'L', 'url' => '/l']);
    $this->assertCount(Settings::FOOTER_LINKS_MAX, Settings::sanitizeFooterLinks($many));
  }
}
