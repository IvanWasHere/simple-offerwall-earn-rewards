<?php

namespace SimpleOfferwall\Network;

use SimpleOfferwall\Network\Dto\SurveyListResponse;
use SimpleOfferwall\Network\Dto\SurveyRequest;
use SimpleOfferwall\Services\CoinLedger;
use SimpleOfferwall\Services\PostbackParamMapper;
use SimpleOfferwall\Services\RewardCalculator;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * BitLabs Survey API (survey_api mode) — https://developer.bitlabs.ai/reference/getsurveysv2
 *
 *   GET https://api.bitlabs.ai/v2/client/surveys   headers X-Api-Token, X-User-Id
 *
 * We call it from the server, so BitLabs must enable the client_ip / client_useragent parameters for the app.
 */
class BitlabsSurveysAdapter extends AbstractAdapter
{
  public function getNetworkCode(): string
  {
    return 'bitlabs_surveys';
  }

  public function getIntegrationMode(): string
  {
    return 'survey_api';
  }

  public function getDisplayName(): string
  {
    return 'BitLabs Surveys API';
  }

  public function getAdminSettingsSchema(): array
  {
    return [
      self::field('api_token', 'App API token (ask BitLabs to enable server-side requests with client_ip)', 'secret', true),
      self::field('app_secret', 'App secret (verifies callbacks)', 'secret', true),
      BitlabsDefaults::rewardModeField(),
    ];
  }

  public function getSurveyList(SurveyRequest $req): SurveyListResponse
  {
    $params = ['sdk' => 'CUSTOM', 'client_useragent' => $req->userAgent];
    if (filter_var($req->ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
      $params['client_ip'] = $req->ip;
    }
    $r = $this->http->get(BitlabsDefaults::API_BASE . 'surveys', $params, BitlabsDefaults::headers((string) $this->credential('api_token', ''), $req->externalIdentifier, $req->userAgent), 15);
    $data = $r['json']['data'] ?? null;
    if ($r['error'] || $r['status'] !== 200 || !is_array($data)) {
      $msg = $r['error'] ?: 'HTTP ' . $r['status'] . ' ' . (string) ($r['json']['error']['details']['msg'] ?? '');
      return new SurveyListResponse(error: trim($msg), httpStatus: (int) $r['status']);
    }
    $surveys = array_map(fn($s) => $this->normalize($s, $req->deviceId), array_values(array_filter((array) ($data['surveys'] ?? []), 'is_array')));
    if ($req->minimumPayout) {
      $surveys = array_filter($surveys, fn($s) => $s['cpi'] >= $req->minimumPayout);
    }
    $key = ['payout' => 'cpi', 'loi' => 'loi', 'cr' => 'cr'][$req->sort ?? ''] ?? null;
    if ($key) {
      usort($surveys, fn($a, $b) => $key === 'loi' ? $a[$key] <=> $b[$key] : $b[$key] <=> $a[$key]);
    }
    return new SurveyListResponse(surveys: array_slice(array_values($surveys), 0, $req->numSurveys ?? 20));
  }

  /** BitLabs survey → the fields SurveyService::card() reads, where cpi is in coins. */
  public function normalize(array $s, ?int $deviceId = null): array
  {
    $usd = BitlabsDefaults::number($s['cpi'] ?? null) ?? 0.0;
    $coins = RewardCalculator::mode($this->provider) === 'currency' ? BitlabsDefaults::number($s['value'] ?? null) : null;
    $cat = is_array($s['category'] ?? null) ? $s['category'] : [];
    return [
      'id' => PostbackParamMapper::numericId((string) ($s['id'] ?? '')),
      'url' => BitlabsDefaults::tagUrl((string) ($s['click_url'] ?? ''), 'tags', 'custom_1', $deviceId),
      'cpi' => $coins ?? $usd * CoinLedger::rate(),
      'loi' => (int) ceil((float) ($s['loi'] ?? 0)),
      'cr' => (float) ($s['cr'] ?? 0),
      'category' => (string) ($cat['name'] ?? 'General'),
      'category_icon_svg' => $cat['icon_url'] ?? null,
      'rating_average' => $s['rating'] ?? null,
    ];
  }

  public function getDefaultWhitelistIps(): array
  {
    return BitlabsDefaults::WHITELIST;
  }

  public function getDefaultPostbackMap(): ?array
  {
    return BitlabsDefaults::postbackMap(false);
  }

  public function getCallbackQueryTemplate(): ?string
  {
    return BitlabsDefaults::callbackQuery(false);
  }

  public function getSamplePostback(): array
  {
    return BitlabsDefaults::samplePostback(false);
  }
}
