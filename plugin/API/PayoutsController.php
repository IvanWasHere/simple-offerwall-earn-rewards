<?php

namespace SimpleOfferwall\API;

use SimpleOfferwall\Models\Payouts;
use SimpleOfferwall\Services\PayoutService;

if (!defined('ABSPATH')) {
  exit();
}

class PayoutsController extends BaseController
{
  public function list()
  {
    return $this->run(function () {
      $u = $this->requireUser();
      return array_map(fn($p) => PayoutService::toPublic($p), Payouts::findAllBy(['user_id' => (int) $u->id], 'id DESC', 200));
    });
  }

  public function create()
  {
    return $this->run(fn() => $this->response(PayoutService::toPublic(PayoutService::create($this->requireUser(), $this->body())), 201));
  }

  public function methods()
  {
    return $this->run(fn() => PayoutService::methodsForUser($this->requireUser()));
  }
}
