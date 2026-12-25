<?php

namespace SimpleOfferwall\Network;

use SimpleOfferwall\Network\Dto\SurveyListResponse;
use SimpleOfferwall\Network\Dto\SurveyRequest;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * ayeT-Studios Surveywall API (survey_api mode) — §3.1, §3.2, §9.1.
 */
class AyetstudiosAdapter extends AbstractAdapter
{
  public const API_BASE = 'https://www.ayetstudios.com/surveys/surveywall_api/';

  public function getNetworkCode(): string
  {
    return 'ayetstudios';
  }

  public function getIntegrationMode(): string
  {
    return 'survey_api';
  }

  public function getDisplayName(): string
  {
    return 'ayeT-Studios Surveywall';
  }

  public function getAdminSettingsSchema(): array
  {
    return [
      self::field('adslot_id', 'Adslot ID', 'number', true),
      self::field('profiling_hash', 'Profiling Data Validation Hash', 'secret', false),
      self::field('profilers_url', 'Profiler questions URL (optional JSON endpoint)', 'text', false),
      self::field('default_sort', 'Default sort', 'select', false, 'extra', ['options' => ['cr', 'loi', 'payout', 'eepm', 'cph']]),
      self::field('min_payout', 'Minimum payout (CPI)', 'number', false, 'extra'),
      self::field('num_surveys', 'Surveys per request', 'number', false, 'extra'),
      self::field('profiler_questions', 'Profiler questions (JSON: [{question_id, kind, label, options:[{value,label}]}])', 'json', false, 'extra'),
      AyetstudiosDefaults::rewardModeField(),
    ];
  }

  public function getSurveyList(SurveyRequest $req): SurveyListResponse
  {
    $params = $this->buildSurveyParams($req);
    $r = $this->http->get(self::API_BASE . rawurlencode((string) $req->adslotId), $params, [], 15);
    if ($r['error']) {
      return new SurveyListResponse(error: $r['error'], httpStatus: 0);
    }
    return SurveyListResponse::fromApiResponse($r['json'] ?? [], $r['status']);
  }

  /** Public for unit tests: the exact query string we send, including the profile hash. */
  public function buildSurveyParams(SurveyRequest $req): array
  {
    $params = [
      'external_identifier' => $req->externalIdentifier,
      'user_agent' => $req->userAgent,
      'num_surveys' => $req->numSurveys ?? (int) $this->extra('num_surveys', 20),
      'survey_sorting' => $req->sort ?? $this->extra('default_sort', 'cr'),
    ];
    // a private/loopback IP (local dev, internal proxy) can't be geo-targeted: let ayeT use the caller's IP
    if (filter_var($req->ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
      $params['ip'] = $req->ip;
    }
    if ($req->language !== '') {
      $params['language'] = $req->language;
    }
    if ($req->clientHints) {
      $params['client_hints'] = $req->clientHints;
    }
    if ($req->targeting) {
      $params['targeting'] = $req->targeting;
    }
    $minPayout = $req->minimumPayout ?? $this->extra('min_payout');
    if ($minPayout !== null && $minPayout !== '' && (float) $minPayout > 0) {
      $params['minimum_payout'] = (float) $minPayout;
    }
    if ($req->deviceId) {
      $params['custom_1'] = (string) $req->deviceId; // our user_device_id (§3.3)
    }
    foreach ($req->profileAnswers as $qid => $answer) {
      $params['q' . $qid] = $answer;
    }
    if ($req->profileAnswers && $this->credential('profiling_hash')) {
      $params['hash'] = $this->signProfile($params);
    }
    ksort($params);
    return $params;
  }

  /** hash = hmac_sha256(http_build_query(sorted params excluding hash), profiling hash) — §3.2 */
  public function signProfile(array $params): string
  {
    unset($params['hash']);
    ksort($params);
    return hash_hmac('sha256', http_build_query($params), (string) $this->credential('profiling_hash', ''));
  }

  public function validateProfileHash(array $params, string $hash): bool
  {
    return hash_equals($this->signProfile($params), $hash);
  }

  /**
   * Profiling questions: admin-pasted JSON (extra_settings.profiler_questions) or the cached
   * result of the optional profilers_url fetch (refreshed by the ow_earn_reward_refresh_profilers cron).
   * @return array[] [{question_id, kind: text|select|multiselect, label, options?: [{value,label}]}]
   */
  public function getProfileQuestions(): array
  {
    $q = $this->extra('profiler_questions');
    if (is_string($q)) {
      $q = json_decode($q, true);
    }
    if (!is_array($q) || !$q) {
      $q = $this->extra('profiler_questions_cache', []);
    }
    return self::normalizeQuestions(is_array($q) ? $q : []);
  }

  public function fetchProfileQuestions(): ?array
  {
    $url = $this->credential('profilers_url');
    if (!$url || !$this->http) {
      return null;
    }
    $r = $this->http->get($url, ['adslot' => $this->getAdslot()]);
    $list = $r['json']['survey_profilers'] ?? $r['json']['questions'] ?? $r['json'] ?? null;
    return is_array($list) ? self::normalizeQuestions($list) : null;
  }

  public static function normalizeQuestions(array $list): array
  {
    $out = [];
    foreach ($list as $q) {
      if (!is_array($q)) {
        continue;
      }
      $id = (int) ($q['question_id'] ?? $q['id'] ?? 0);
      if ($id <= 0) {
        continue;
      }
      $kind = in_array($q['kind'] ?? $q['type'] ?? '', ['text', 'select', 'multiselect', 'date', 'number'], true) ? ($q['kind'] ?? $q['type']) : 'text';
      $options = [];
      foreach ((array) ($q['options'] ?? $q['answers'] ?? []) as $k => $o) {
        $options[] = is_array($o)
          ? ['value' => (string) ($o['value'] ?? $o['id'] ?? $k), 'label' => (string) ($o['label'] ?? $o['text'] ?? $o['value'] ?? $k)]
          : ['value' => (string) $k, 'label' => (string) $o];
      }
      $out[] = ['question_id' => $id, 'kind' => $kind, 'label' => (string) ($q['label'] ?? $q['question'] ?? "Question {$id}"), 'options' => $options];
    }
    return $out;
  }

  public function getDefaultWhitelistIps(): array
  {
    return AyetstudiosDefaults::WHITELIST;
  }

  public function refreshWhitelistIps(): ?array
  {
    return AyetstudiosDefaults::fetchWhitelist($this->http);
  }

  public function getDefaultPostbackMap(): ?array
  {
    return AyetstudiosDefaults::postbackMap();
  }

  public function getSamplePostback(): array
  {
    return AyetstudiosDefaults::samplePostback();
  }
}
