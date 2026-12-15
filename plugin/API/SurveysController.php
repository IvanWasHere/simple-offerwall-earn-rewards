<?php

namespace SimpleOfferwall\API;

use SimpleOfferwall\Services\SurveyService;

if (!defined('ABSPATH')) {
  exit();
}

class SurveysController extends BaseController
{
  public function list()
  {
    return $this->run(fn() => SurveyService::list($this->requireUser(), $this->request));
  }

  public function open()
  {
    return $this->run(fn() => SurveyService::openToken($this->requireUser(), (string) ($this->body()['token'] ?? '')));
  }
}
