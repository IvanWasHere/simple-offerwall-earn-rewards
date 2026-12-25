<?php

use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Support\Settings;

final class FaqTest extends TestCase
{
  protected function setUp(): void
  {
    $GLOBALS['ow_earn_reward_test_options'] = [];
    Settings::flush();
  }

  public function test_built_in_questions_until_the_admin_saves(): void
  {
    $this->assertNotEmpty(Settings::faqItems());
    $this->assertSame(Settings::defaultFaq(), Settings::faqItems());
  }

  public function test_saved_list_replaces_the_built_in_one_even_when_empty(): void
  {
    update_option(Settings::OPTION, ['faq_items' => [['question' => 'Q1', 'answer' => 'A1']]]);
    Settings::flush();
    $this->assertSame([['question' => 'Q1', 'answer' => 'A1']], Settings::faqItems());

    update_option(Settings::OPTION, ['faq_items' => []]);
    Settings::flush();
    $this->assertSame([], Settings::faqItems());
  }

  public function test_sanitizes_questions_and_answers(): void
  {
    $out = Settings::sanitizeFaq([
      ['question' => '  <b>Bold</b> question ', 'answer' => "Line 1\r\nSee <a href=\"/support\" onclick=\"x()\">support</a> <script>alert(1)</script><strong>now</strong>"],
      ['question' => 'Bad link', 'answer' => '<a href="javascript:alert(1)">x</a>'],
      ['question' => '', 'answer' => 'no question'],
      ['question' => 'No answer', 'answer' => '   '],
      ['question' => 'Too long', 'answer' => str_repeat('a', Settings::FAQ_ANSWER_MAX + 1)],
      'not an array',
    ]);
    $this->assertSame('Bold question', $out[0]['question']);
    $this->assertSame("Line 1\nSee <a href=\"/support\">support</a> alert(1)<strong>now</strong>", $out[0]['answer']);
    $this->assertStringNotContainsString('javascript', $out[1]['answer']);
    $this->assertCount(2, $out);
    $this->assertSame([], Settings::sanitizeFaq('nope'));
  }

  public function test_caps_the_number_of_questions(): void
  {
    $many = array_fill(0, Settings::FAQ_MAX + 5, ['question' => 'Q', 'answer' => 'A']);
    $this->assertCount(Settings::FAQ_MAX, Settings::sanitizeFaq($many));
  }
}
