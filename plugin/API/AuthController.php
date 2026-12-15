<?php

namespace SimpleOfferwall\API;

use SimpleOfferwall\Services\AuthService;

if (!defined('ABSPATH')) {
  exit();
}

class AuthController extends BaseController
{
  public function register()
  {
    return $this->run(fn() => $this->response(AuthService::register($this->body(), $this->request), 201));
  }

  public function login()
  {
    return $this->run(fn() => AuthService::login($this->body(), $this->request));
  }

  public function logout()
  {
    return $this->run(function () {
      $this->requireUser();
      AuthService::logout($this->session);
      return new \WP_REST_Response(null, 204);
    });
  }
}
