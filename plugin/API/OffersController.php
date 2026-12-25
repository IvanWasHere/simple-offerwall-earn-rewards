<?php

namespace SimpleOfferwall\API;

use SimpleOfferwall\Services\OfferService;

if (!defined('ABSPATH')) {
  exit();
}

class OffersController extends BaseController
{
  public function list()
  {
    return $this->run(fn() => OfferService::listForUser($this->requireUser(), $this->request));
  }

  public function show()
  {
    return $this->run(fn() => OfferService::show($this->requireUser(), $this->int('id'), $this->request));
  }

  public function open()
  {
    return $this->run(fn() => OfferService::open($this->requireUser(), (string) $this->param('id'), $this->request));
  }
}
