<?php

namespace SimpleOfferwall\Network\Dto;

if (!defined('ABSPATH')) {
  exit();
}

final class SurveyListResponse
{
  public function __construct(
    public array $filters = [],
    public array $surveywall = [],
    public array $profiler = ['missing_profiler' => false, 'missing_profiler_qualifications' => 0],
    /** @var array[] raw survey objects (§3.1 fields) */
    public array $surveys = [],
    public ?string $error = null,
    public int $httpStatus = 200,
  ) {
  }

  public static function fromApiResponse(array $json, int $status = 200): self
  {
    if ($status === 401) {
      return new self(error: 'profiling_hash_mismatch', httpStatus: 401);
    }
    if (($json['status'] ?? '') !== 'success') {
      return new self(error: (string) ($json['message'] ?? $json['error'] ?? 'upstream_error'), httpStatus: $status);
    }
    return new self(
      filters: (array) ($json['filters'] ?? []),
      surveywall: (array) ($json['surveywall'] ?? []),
      profiler: (array) ($json['profiler'] ?? []) + ['missing_profiler' => false, 'missing_profiler_qualifications' => 0],
      surveys: array_values(array_filter((array) ($json['surveys'] ?? []), 'is_array')),
      httpStatus: $status,
    );
  }
}
