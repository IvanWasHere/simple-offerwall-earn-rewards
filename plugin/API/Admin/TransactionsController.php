<?php

namespace SimpleOfferwall\API\Admin;

use SimpleOfferwall\API\BaseController;
use SimpleOfferwall\Models\Transactions;
use SimpleOfferwall\Services\AuditService;
use SimpleOfferwall\Services\PostbackService;
use SimpleOfferwall\Support\ApiException;

if (!defined('ABSPATH')) {
  exit();
}

class TransactionsController extends BaseController
{
  public function index()
  {
    return $this->run(function () {
      [$page, $per] = $this->page();
      $where = '1=1';
      $args = [];
      foreach (['network', 'type', 'status', 'callback_type'] as $f) {
        if ($v = sanitize_text_field((string) $this->param($f, ''))) {
          $where .= " AND {$f} = %s";
          $args[] = $v;
        }
      }
      if ($uid = $this->int('user_id')) {
        $where .= ' AND user_id = %d';
        $args[] = $uid;
      }
      if ($q = sanitize_text_field((string) $this->param('search', ''))) {
        $where .= ' AND (network_transaction_id = %s OR external_identifier = %s OR offer_name LIKE %s)';
        global $wpdb;
        array_push($args, $q, $q, '%' . $wpdb->esc_like($q) . '%');
      }
      if ($from = sanitize_text_field((string) $this->param('from', ''))) {
        $where .= ' AND created_at >= %s';
        $args[] = $from . ' 00:00:00';
      }
      if ($to = sanitize_text_field((string) $this->param('to', ''))) {
        $where .= ' AND created_at <= %s';
        $args[] = $to . ' 23:59:59';
      }
      return Transactions::paginate($where, $args, $page, $per);
    });
  }

  public function reverse()
  {
    return $this->run(function () {
      $tx = Transactions::findById($this->int('id')) ?? throw new ApiException('ow_earn_reward_not_found', 'Transaction not found', 404);
      if ($tx->type !== 'credit') {
        throw new ApiException('ow_earn_reward_invalid_state', 'Only credit transactions can be reversed (use a negative grant for adjustments).', 409);
      }
      $reason = (string) ($this->body()['reason'] ?? 'manual reversal');
      if (!PostbackService::reverseTransaction($tx, 'r-manual-' . $tx->id . '-' . time(), $reason, ['manual' => true, 'admin_id' => \SimpleOfferwall\Support\AdminGate::actorId()])) {
        throw new ApiException('ow_earn_reward_invalid_state', 'Transaction is already reversed.', 409);
      }
      AuditService::log('transaction_reversed', 'transaction', (int) $tx->id, ['reason' => $reason]);
      return Transactions::findById((int) $tx->id);
    });
  }

  public function approve()
  {
    return $this->run(function () {
      $tx = Transactions::findById($this->int('id')) ?? throw new ApiException('ow_earn_reward_not_found', 'Transaction not found', 404);
      if (!PostbackService::approve($tx)) {
        throw new ApiException('ow_earn_reward_invalid_state', 'Only held or pending transactions can be approved.', 409);
      }
      return Transactions::findById((int) $tx->id);
    });
  }
}
