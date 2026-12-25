<?php

namespace SimpleOfferwall\Services;

if (!defined('ABSPATH')) {
  exit();
}

/** Result of FraudService::evaluate(): the strongest action across matched rules + built-in checks. */
final class FraudDecision
{
  public const PRIORITY = ['allow' => 0, 'flag' => 1, 'review' => 2, 'void' => 3, 'block' => 4];

  public function __construct(
    public string $action = 'allow',
    public ?int $ruleId = null,
    public array $matches = [],
    public ?string $reason = null,
  ) {
  }

  public function escalate(string $action, ?int $ruleId, string $reason): void
  {
    $this->matches[] = ['action' => $action, 'rule_id' => $ruleId, 'reason' => $reason];
    if ((self::PRIORITY[$action] ?? 0) > (self::PRIORITY[$this->action] ?? 0)) {
      $this->action = $action;
      $this->ruleId = $ruleId;
      $this->reason = $reason;
    }
  }

  public function isBlocked(): bool
  {
    return $this->action === 'block';
  }
}
