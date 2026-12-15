<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_sow_surveys (plan §5). */
class Surveys extends BaseModel
{
  protected $table = 'sow_surveys';
}
