<?php

namespace SimpleOfferwall\API;

use SimpleOfferwall\Services\ShoutboxService;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

class ShoutboxController extends BaseController
{
  public function feed()
  {
    return $this->run(function () {
      $u = $this->requireUser();
      $elig = ShoutboxService::canPost($u);
      return [
        'enabled' => (bool) Settings::get('shoutbox_enabled', true),
        'messages' => Settings::get('shoutbox_enabled', true) ? ShoutboxService::feed($this->int('before') ?: null, $this->int('limit', 50)) : [],
        'can_post' => $elig['ok'] && Settings::get('shoutbox_enabled', true),
        'eligibility' => $elig,
        'max_length' => (int) Settings::get('shoutbox_max_length', 280),
      ];
    });
  }

  public function post()
  {
    return $this->run(fn() => $this->response(['message' => ShoutboxService::post($this->requireUser(), (string) ($this->body()['message'] ?? ''))], 201));
  }
}
