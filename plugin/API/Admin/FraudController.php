<?php

namespace SimpleOfferwall\API\Admin;

use SimpleOfferwall\API\BaseController;
use SimpleOfferwall\Models\FraudEvents;
use SimpleOfferwall\Models\FraudRules;
use SimpleOfferwall\Models\Providers;
use SimpleOfferwall\Services\AuditService;
use SimpleOfferwall\Services\NetworkRegistry;
use SimpleOfferwall\Services\RuleEvaluator;
use SimpleOfferwall\Support\ApiException;

if (!defined('ABSPATH')) {
  exit();
}

class FraudController extends BaseController
{
  public function rules()
  {
    return $this->run(fn() => FraudRules::findAllBy([], 'scope ASC, id ASC', 500));
  }

  private function validated(array $in, ?object $existing = null): array
  {
    $data = [];
    if (isset($in['name']) || !$existing) {
      $data['name'] = mb_substr(trim(sanitize_text_field((string) ($in['name'] ?? ''))), 0, 120);
      if ($data['name'] === '') {
        throw new ApiException('ow_earn_reward_invalid_rule', 'Name is required.', 422);
      }
    }
    if (isset($in['scope']) || !$existing) {
      if (!in_array($in['scope'] ?? '', ['signup', 'login', 'postback', 'payout', 'ticket'], true)) {
        throw new ApiException('ow_earn_reward_invalid_rule', 'Scope must be signup, login, postback, payout or ticket.', 422);
      }
      $data['scope'] = $in['scope'];
    }
    if (isset($in['action']) || !$existing) {
      if (!in_array($in['action'] ?? '', ['block', 'flag', 'review', 'void'], true)) {
        throw new ApiException('ow_earn_reward_invalid_rule', 'Action must be block, flag, review or void.', 422);
      }
      $data['action'] = $in['action'];
    }
    if (isset($in['expression']) || !$existing) {
      $expr = $in['expression'] ?? null;
      if (is_string($expr)) {
        $expr = json_decode($expr, true);
      }
      if ($err = RuleEvaluator::validate($expr)) {
        throw new ApiException('ow_earn_reward_invalid_rule', esc_html('Invalid expression: ' . $err), 422);
      }
      $data['expression'] = $expr;
    }
    if (isset($in['is_enabled'])) {
      $data['is_enabled'] = $in['is_enabled'] ? 1 : 0;
    }
    $data['updated_at'] = current_time('mysql');
    return $data;
  }

  public function createRule()
  {
    return $this->run(function () {
      $data = $this->validated($this->body());
      $data['created_at'] = $data['updated_at'];
      $data['is_enabled'] = $data['is_enabled'] ?? 1;
      $id = FraudRules::insertRow($data);
      AuditService::log('fraud_rule_created', 'fraud_rule', $id, $data);
      return $this->response(FraudRules::findById($id), 201);
    });
  }

  public function updateRule()
  {
    return $this->run(function () {
      $rule = FraudRules::findById($this->int('id')) ?? throw new ApiException('ow_earn_reward_not_found', 'Rule not found', 404);
      $data = $this->validated($this->body(), $rule);
      FraudRules::updateRow((int) $rule->id, $data);
      AuditService::log('fraud_rule_updated', 'fraud_rule', (int) $rule->id, $data);
      return FraudRules::findById((int) $rule->id);
    });
  }

  public function deleteRule()
  {
    return $this->run(function () {
      $rule = FraudRules::findById($this->int('id')) ?? throw new ApiException('ow_earn_reward_not_found', 'Rule not found', 404);
      FraudRules::deleteRow((int) $rule->id);
      AuditService::log('fraud_rule_deleted', 'fraud_rule', (int) $rule->id, ['name' => $rule->name]);
      return ['ok' => true];
    });
  }

  /** Test a rule expression against a sample context without saving. */
  public function testRule()
  {
    return $this->run(function () {
      $in = $this->body();
      $expr = is_string($in['expression'] ?? null) ? json_decode($in['expression'], true) : ($in['expression'] ?? null);
      if ($err = RuleEvaluator::validate($expr)) {
        throw new ApiException('ow_earn_reward_invalid_rule', esc_html($err), 422);
      }
      return ['matches' => RuleEvaluator::evaluate($expr, (array) ($in['context'] ?? []))];
    });
  }

  public function events()
  {
    return $this->run(function () {
      [$page, $per] = $this->page();
      $where = '1=1';
      $args = [];
      foreach (['event_type', 'severity', 'ip'] as $f) {
        if ($v = sanitize_text_field((string) $this->param($f, ''))) {
          $where .= " AND {$f} = %s";
          $args[] = $v;
        }
      }
      if ($uid = $this->int('user_id')) {
        $where .= ' AND user_id = %d';
        $args[] = $uid;
      }
      if ($this->param('hide_info')) {
        $where .= " AND severity <> 'info'";
      }
      return FraudEvents::paginate($where, $args, $page, $per);
    });
  }

  public function whitelistIps()
  {
    return $this->run(function () {
      $out = [];
      foreach (Providers::all_() as $p) {
        $adapter = NetworkRegistry::instantiate($p);
        $out[] = ['network' => $p->code, 'display_name' => $p->display_name, 'ips' => $adapter ? $adapter->getPostbackWhitelistIps() : [], 'custom' => is_array($p->ip_whitelist) && $p->ip_whitelist, 'refreshed_at' => $p->ip_whitelist_refreshed_at];
      }
      return $out;
    });
  }

  public function refreshWhitelist()
  {
    return $this->run(function () {
      $code = sanitize_key((string) $this->param('network', ''));
      $results = [];
      foreach (Providers::all_() as $p) {
        if ($code && $p->code !== $code) {
          continue;
        }
        $results[$p->code] = NetworksController::refreshProviderWhitelist($p);
      }
      return $results;
    });
  }
}
