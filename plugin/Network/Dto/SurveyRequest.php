<?php

namespace SimpleOfferwall\Network\Dto;

if (!defined('ABSPATH')) {
  exit();
}

final class SurveyRequest
{
  public function __construct(
    public int $adslotId,
    public string $externalIdentifier,
    public string $ip,
    public string $userAgent,
    public string $language = '',
    public ?string $clientHints = null,
    public ?string $targeting = null,
    public ?int $numSurveys = 20,
    public ?string $sort = null,
    public ?float $minimumPayout = null,
    /** @var array<int|string,string> questionId => answer */
    public array $profileAnswers = [],
    public ?int $deviceId = null,
  ) {
  }
}
