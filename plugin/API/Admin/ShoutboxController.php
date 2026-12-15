<?php

namespace SimpleOfferwall\API\Admin;

use SimpleOfferwall\API\BaseController;
use SimpleOfferwall\Services\ShoutboxService;

if (!defined('ABSPATH')) {
  exit();
}

class ShoutboxController extends BaseController
{
  public function feed()
  {
    return $this->run(fn() => ['messages' => ShoutboxService::feed($this->int('before') ?: null, $this->int('limit', 50), true, $this->int('user_id') ?: null, (bool) $this->param('include_hidden', true))]);
  }

  public function hide()
  {
    return $this->run(function () {
      ShoutboxService::setHidden($this->int('id'), true);
      return ['ok' => true];
    });
  }

  public function unhide()
  {
    return $this->run(function () {
      ShoutboxService::setHidden($this->int('id'), false);
      return ['ok' => true];
    });
  }
}
