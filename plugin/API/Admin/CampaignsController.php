<?php

namespace SimpleOfferwall\API\Admin;

use SimpleOfferwall\API\BaseController;
use SimpleOfferwall\Services\CampaignStatsService;

if (!defined('ABSPATH')) {
  exit();
}

class CampaignsController extends BaseController
{
  public function index()
  {
    return $this->run(function () {
      [$page, $per] = $this->page();
      $range = max(1, min(365, (int) $this->param('range', 30)));
      $window = in_array($this->int('window', 30), [7, 14, 30, 60], true) ? $this->int('window', 30) : 30;
      return CampaignStatsService::listCampaigns($range, (string) $this->param('sort', 'payout_usd'), sanitize_text_field((string) $this->param('search', '')), $page, $per, $window);
    });
  }

  public function stats()
  {
    return $this->run(function () {
      $days = max(1, min(365, $this->int('days', 30)));
      $window = in_array($this->int('window', 30), [7, 14, 30, 60], true) ? $this->int('window', 30) : 30;
      return CampaignStatsService::campaignDetail(sanitize_key((string) $this->param('network')), $this->int('campaign_id'), $days, (string) $this->param('metric', 'clicks'), $window);
    });
  }
}
