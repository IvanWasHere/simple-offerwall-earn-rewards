<?php

use PHPUnit\Framework\TestCase;
use SimpleOfferwall\Network\AyetstudiosAdapter;
use SimpleOfferwall\Network\Dto\SurveyRequest;
use SimpleOfferwall\Network\Dto\SurveyListResponse;

final class AyetstudiosAdapterTest extends TestCase
{
  private function adapter(string $secret = 'test-secret'): AyetstudiosAdapter
  {
    return new AyetstudiosAdapter((object) ['extra_settings' => []], ['adslot_id' => '17330', 'profiling_hash' => $secret]);
  }

  public function test_sign_profile_matches_known_hmac(): void
  {
    // §3.2 canonical example
    $params = ['external_identifier' => 'testuser1234', 'q5' => '1995-05-31', 'q6' => '20500', 'q7' => '8'];
    $expected = hash_hmac('sha256', 'external_identifier=testuser1234&q5=1995-05-31&q6=20500&q7=8', 'test-secret');
    $this->assertSame($expected, $this->adapter()->signProfile($params));
    // order independence + hash excluded
    $shuffled = ['q7' => '8', 'hash' => 'ignored', 'q5' => '1995-05-31', 'external_identifier' => 'testuser1234', 'q6' => '20500'];
    $this->assertSame($expected, $this->adapter()->signProfile($shuffled));
  }

  public function test_validate_profile_hash_rejects_tampered_params(): void
  {
    $a = $this->adapter();
    $params = ['external_identifier' => 'sowpl-1', 'q5' => '1995-05-31'];
    $hash = $a->signProfile($params);
    $this->assertTrue($a->validateProfileHash($params, $hash));
    $this->assertFalse($a->validateProfileHash(['external_identifier' => 'sowpl-1', 'q5' => '1990-01-01'], $hash));
    $this->assertFalse($this->adapter('other')->validateProfileHash($params, $hash));
  }

  public function test_build_survey_params_signs_everything_including_custom_1(): void
  {
    $a = $this->adapter();
    $req = new SurveyRequest(17330, 'sowpl-4287', '203.0.113.4', 'UA', 'de,en', null, 'desktop', 20, 'cr', null, [5 => '1995-05-31', 7 => '8'], 12);
    $p = $a->buildSurveyParams($req);
    $this->assertSame('sowpl-4287', $p['external_identifier']);
    $this->assertSame('12', $p['custom_1']);
    $this->assertSame('1995-05-31', $p['q5']);
    $this->assertArrayHasKey('hash', $p);
    $this->assertTrue($a->validateProfileHash($p, $p['hash']));
    $this->assertSame(array_keys($p), (function ($k) { sort($k); return $k; })(array_keys($p)), 'params are ksorted');
  }

  public function test_no_hash_without_profile_answers(): void
  {
    $p = $this->adapter()->buildSurveyParams(new SurveyRequest(17330, 'sowpl-1', '1.1.1.1', 'UA'));
    $this->assertArrayNotHasKey('hash', $p);
  }

  public function test_survey_list_response_maps_401_and_success(): void
  {
    $this->assertSame('profiling_hash_mismatch', SurveyListResponse::fromApiResponse([], 401)->error);
    $r = SurveyListResponse::fromApiResponse(['status' => 'success', 'surveys' => [['id' => 1, 'cpi' => 32.21]], 'profiler' => ['missing_profiler_qualifications' => 2]]);
    $this->assertNull($r->error);
    $this->assertCount(1, $r->surveys);
    $this->assertSame(2, $r->profiler['missing_profiler_qualifications']);
  }

  public function test_normalize_questions(): void
  {
    $q = AyetstudiosAdapter::normalizeQuestions([
      ['id' => 7, 'type' => 'select', 'question' => 'Gender', 'answers' => ['1' => 'Male', '2' => 'Female']],
      ['question_id' => 5, 'kind' => 'date', 'label' => 'Birthday'],
      ['label' => 'no id'],
    ]);
    $this->assertCount(2, $q);
    $this->assertSame(['value' => '2', 'label' => 'Female'], $q[0]['options'][1]);
    $this->assertSame('date', $q[1]['kind']);
  }
}
