<?php

namespace SimpleOfferwall\API;

use SimpleOfferwall\Services\AuthService;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\Log;
use SimpleOfferwall\WPBones\Routing\API\RestController;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Base REST controller (§4.1 layer 2): input handling, auth, error shaping. No business logic.
 */
abstract class BaseController extends RestController
{
  protected ?object $user = null;
  protected ?object $session = null;

  /** Run a handler, mapping ApiException → WP_Error and unexpected errors → 500. */
  protected function run(callable $fn)
  {
    try {
      $result = $fn();
      if ($result instanceof \WP_REST_Response || $result instanceof \WP_Error) {
        return $result;
      }
      return $this->response($result ?? ['ok' => true]);
    } catch (ApiException $e) {
      return $e->toWpError();
    } catch (\Throwable $e) {
      Log::error(static::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
      return new \WP_Error('ow_earn_reward_server_error', defined('WP_DEBUG') && WP_DEBUG ? wp_specialchars_decode($e->getMessage(), ENT_QUOTES) : __('Something went wrong. Please try again.', 'simple-offerwall-earn-rewards'), ['status' => 500]);
    }
  }

  /** Bearer-token user auth (§7.4); throws 401/403. */
  protected function requireUser(): object
  {
    if (!$this->user) {
      [$this->user, $this->session] = AuthService::authenticate($this->request);
    }
    return $this->user;
  }

  protected function param(string $key, $default = null)
  {
    $v = $this->request->get_param($key);
    return $v === null ? $default : $v;
  }

  protected function int(string $key, int $default = 0): int
  {
    $v = $this->request->get_param($key);
    return is_numeric($v) ? (int) $v : $default;
  }

  protected function body(): array
  {
    $json = $this->request->get_json_params();
    return is_array($json) ? array_merge((array) $this->request->get_body_params(), $json) : (array) $this->request->get_params();
  }

  protected function page(): array
  {
    return [max(1, $this->int('page', 1)), max(1, min(200, $this->int('per_page', 25)))];
  }
}
