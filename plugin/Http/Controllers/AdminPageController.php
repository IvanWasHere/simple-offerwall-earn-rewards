<?php

namespace SimpleOfferwall\Http\Controllers;

use SimpleOfferwall\Services\ThemeService;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Every wp-admin page mounts the React admin SPA (§13.5) on a different initial route.
 */
class AdminPageController extends Controller
{
  private function page(string $page)
  {
    ThemeService::enqueueAdmin($page, false);
    return SimpleOfferwall()->view('admin.app')->with(['page' => $page]);
  }

  public function settings()
  {
    return $this->page('settings');
  }
}
