<?php

namespace SimpleOfferwall\API;

use SimpleOfferwall\Services\LeaderboardService;
use SimpleOfferwall\Services\OfferService;
use SimpleOfferwall\Services\ProfileService;
use SimpleOfferwall\Services\ReferralService;
use SimpleOfferwall\Services\RewardsService;
use SimpleOfferwall\Support\ApiException;

if (!defined('ABSPATH')) {
  exit();
}

/** Portal redesign endpoints: profile, rewards, leaderboard, live feed, walls, notifications. */
class PortalController extends BaseController
{
  private function optionalUser(): ?object
  {
    try {
      return $this->requireUser();
    } catch (ApiException $e) {
      return null;
    }
  }

  public function liveFeed()
  {
    return $this->run(fn() => ProfileService::liveFeed(min(50, max(5, $this->int('limit', 30)))));
  }

  public function leaderboard()
  {
    return $this->run(fn() => LeaderboardService::board((string) $this->param('board', 'surveys'), (string) $this->param('period', 'daily'), $this->optionalUser()));
  }

  public function profile()
  {
    return $this->run(fn() => ProfileService::profile($this->requireUser()));
  }

  public function updateProfile()
  {
    return $this->run(fn() => ProfileService::update($this->requireUser(), $this->body()));
  }

  public function deleteAccount()
  {
    return $this->run(function () {
      ProfileService::deleteAccount($this->requireUser(), (string) ($this->body()['password'] ?? ''));
      return ['ok' => true];
    });
  }

  public function earningsChart()
  {
    return $this->run(fn() => ProfileService::earningsChart($this->requireUser(), (string) $this->param('range', '7d'), sanitize_key((string) $this->param('type', ''))));
  }

  /** Offers the user has started (clicked), with what each one has paid so far. */
  public function tasks()
  {
    return $this->run(fn() => OfferService::startedTasks($this->requireUser(), $this->request));
  }

  /** The tasks of one started offer and which of them can be requested as a payout. */
  public function offerTasks()
  {
    return $this->run(fn() => \SimpleOfferwall\Services\TaskPayoutService::forPortal($this->requireUser(), $this->int('id')));
  }

  public function achievements()
  {
    return $this->run(fn() => ProfileService::achievements($this->requireUser()));
  }

  public function notifications()
  {
    return $this->run(fn() => ProfileService::notifications($this->requireUser()));
  }

  public function walls()
  {
    return $this->run(fn() => ProfileService::walls($this->requireUser()));
  }

  public function providers()
  {
    return $this->run(fn() => ProfileService::providers());
  }

  public function referrals()
  {
    return $this->run(fn() => ReferralService::stats($this->requireUser()));
  }

  public function changeReferralCode()
  {
    return $this->run(function () {
      $u = $this->requireUser();
      ReferralService::changeCode($u, (string) ($this->body()['code'] ?? ''));
      return ReferralService::stats(\SimpleOfferwall\Models\Users::findById((int) $u->id));
    });
  }

  public function dailyBonus()
  {
    return $this->run(fn() => RewardsService::dailyStatus($this->requireUser()));
  }

  public function claimDailyBonus()
  {
    return $this->run(fn() => RewardsService::claimDaily($this->requireUser()));
  }

  public function quests()
  {
    return $this->run(fn() => RewardsService::quests($this->requireUser()));
  }

  public function claimQuest()
  {
    return $this->run(fn() => RewardsService::claimQuest($this->requireUser(), (string) $this->param('key')));
  }

  public function redeemCode()
  {
    return $this->run(function () {
      $u = $this->requireUser();
      \SimpleOfferwall\Services\AuthService::rateLimit('bonus_code', \SimpleOfferwall\Support\ClientContext::ip(), 10);
      return RewardsService::redeemCode($u, (string) ($this->body()['code'] ?? ''));
    });
  }
}
