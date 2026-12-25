<?php

namespace SimpleOfferwall\API;

use SimpleOfferwall\Models\SupportTickets;
use SimpleOfferwall\Services\TaskPayoutService;
use SimpleOfferwall\Services\TicketService;
use SimpleOfferwall\Support\ApiException;

if (!defined('ABSPATH')) {
  exit();
}

class TicketsController extends BaseController
{
  public function create()
  {
    return $this->run(function () {
      $t = TicketService::create($this->requireUser(), $this->body());
      return $this->response(TicketService::toPublic($t) + ['tasks' => TaskPayoutService::forTicket((int) $t->id)], 201);
    });
  }

  public function list()
  {
    return $this->run(function () {
      $u = $this->requireUser();
      [$page, $per] = $this->page();
      $where = 'user_id = %d';
      $args = [(int) $u->id];
      if ($status = sanitize_key((string) $this->param('status', ''))) {
        $where .= ' AND status = %s';
        $args[] = $status;
      }
      $res = SupportTickets::paginate($where, $args, $page, $per);
      $res['items'] = array_map([TicketService::class, 'toPublic'], $res['items']);
      return $res;
    });
  }

  public function show()
  {
    return $this->run(function () {
      $u = $this->requireUser();
      $t = SupportTickets::findById($this->int('id'));
      if (!$t || (int) $t->user_id !== (int) $u->id) {
        throw new ApiException('ow_earn_reward_not_found', esc_html__('Ticket not found.', 'simple-offerwall-earn-rewards'), 404);
      }
      return TicketService::toPublic($t) + ['tasks' => TaskPayoutService::forTicket((int) $t->id)];
    });
  }
}
