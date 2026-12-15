<?php

use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Services\RuleEvaluator;
use SimpleOfferwall\Services\FraudDecision;

final class RuleEvaluatorTest extends TestCase
{
  public function test_plan_example_expression(): void
  {
    $expr = ['and' => [
      ['field' => 'country_code', 'op' => '==', 'value' => 'RU'],
      ['or' => [['field' => 'ip_is_vpn', 'op' => '==', 'value' => true], ['field' => 'user.lifetime_earned', 'op' => '>', 'value' => 100]]],
    ]];
    $this->assertTrue(RuleEvaluator::evaluate($expr, ['country_code' => 'RU', 'ip_is_vpn' => true, 'user' => ['lifetime_earned' => 0]]));
    $this->assertTrue(RuleEvaluator::evaluate($expr, ['country_code' => 'RU', 'ip_is_vpn' => false, 'user' => ['lifetime_earned' => 150]]));
    $this->assertFalse(RuleEvaluator::evaluate($expr, ['country_code' => 'DE', 'ip_is_vpn' => true]));
    $this->assertFalse(RuleEvaluator::evaluate($expr, ['country_code' => 'RU', 'ip_is_vpn' => false, 'user' => ['lifetime_earned' => 10]]));
  }

  public function test_seeded_rules(): void
  {
    $this->assertTrue(RuleEvaluator::evaluate(['field' => 'user.age_days', 'op' => '<', 'value' => 7], ['user' => ['age_days' => 2]]));
    $this->assertFalse(RuleEvaluator::evaluate(['field' => 'user.age_days', 'op' => '<', 'value' => 7], ['user' => ['age_days' => 7]]));
    $this->assertTrue(RuleEvaluator::evaluate(['field' => 'user.country_code', 'op' => 'in', 'value' => ['RU', 'IR', 'KP']], ['user' => ['country_code' => 'ir']]));
    $this->assertTrue(RuleEvaluator::evaluate(['field' => 'user.tickets_granted_last_30d', 'op' => '>=', 'value' => 2], ['user' => ['tickets_granted_last_30d' => 2]]));
    $this->assertTrue(RuleEvaluator::evaluate(['field' => 'device.is_banned', 'op' => '==', 'value' => true], ['device' => ['is_banned' => true]]));
    $this->assertFalse(RuleEvaluator::evaluate(['field' => 'device.is_banned', 'op' => '==', 'value' => true], ['device' => ['is_banned' => false]]));
  }

  public function test_operators_and_missing_fields(): void
  {
    $this->assertTrue(RuleEvaluator::compare('gmail.com', 'contains', 'mail'));
    $this->assertTrue(RuleEvaluator::compare(['a', 'b'], 'contains', 'b'));
    $this->assertTrue(RuleEvaluator::compare('DE', 'not_in', ['RU']));
    $this->assertTrue(RuleEvaluator::compare('5', '==', 5));
    $this->assertFalse(RuleEvaluator::compare(null, '>', 1), 'missing value never satisfies >');
    $this->assertFalse(RuleEvaluator::evaluate(['field' => 'x', 'op' => 'bogus', 'value' => 1], ['x' => 1]));
    $this->assertTrue(RuleEvaluator::evaluate(['not' => ['field' => 'x', 'op' => '==', 'value' => 1]], ['x' => 2]));
  }

  public function test_validation(): void
  {
    $this->assertNull(RuleEvaluator::validate(['and' => [['field' => 'a', 'op' => '==', 'value' => 1]]]));
    $this->assertNotNull(RuleEvaluator::validate(['and' => []]));
    $this->assertNotNull(RuleEvaluator::validate(['field' => 'a', 'op' => '=~']));
    $this->assertNotNull(RuleEvaluator::validate('x'));
  }

  public function test_decision_escalates_to_strongest_action(): void
  {
    $d = new FraudDecision();
    $d->escalate('flag', 1, 'a');
    $d->escalate('block', 2, 'b');
    $d->escalate('review', 3, 'c');
    $this->assertSame('block', $d->action);
    $this->assertSame(2, $d->ruleId);
    $this->assertCount(3, $d->matches);
  }
}
