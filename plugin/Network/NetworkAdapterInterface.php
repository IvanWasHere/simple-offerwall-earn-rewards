<?php

namespace SimpleOfferwall\Network;

use SimpleOfferwall\Network\Dto\OfferListRequest;
use SimpleOfferwall\Network\Dto\SurveyListResponse;
use SimpleOfferwall\Network\Dto\SurveyRequest;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Network adapter contract (§9, extended in §9.2).
 * Methods that don't apply to an adapter's integration mode throw UnsupportedOperation.
 */
interface NetworkAdapterInterface
{
  public function getNetworkCode(): string;
  public function getIntegrationMode(): string; // survey_api | offerwall_api | static_api | iframe | redirect
  public function getDisplayName(): string;
  /** Fields the admin Networks page renders: [{key, label, type: text|secret|number|select|bool|json, required, options?, in: credentials|extra}] */
  public function getAdminSettingsSchema(): array;

  // survey_api
  public function getAdslot(): int;
  public function getSurveyList(SurveyRequest $req): SurveyListResponse;
  public function validateProfileHash(array $params, string $hash): bool;
  public function getProfileQuestions(): array;

  // offerwall_api
  public function getOfferList(object $user, OfferListRequest $req): array;

  // static_api
  public function fetchOfferCatalog(): array;
  public function getCatalogRefreshIntervalSec(): int;

  // iframe / redirect
  public function buildOfferwallUrl(object $user, array $opts = []): string;

  // postbacks
  public function verifyPostbackSignature(array $raw, array $signatureSpec): bool;
  public function getPostbackWhitelistIps(): array;
  public function getDefaultWhitelistIps(): array;
  public function refreshWhitelistIps(): ?array;
  public function getPostbackEndpoint(): string;
  public function getDefaultPostbackMap(): ?array;
  public function getSamplePostback(): array;
}
