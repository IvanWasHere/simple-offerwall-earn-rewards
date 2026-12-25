<?php

namespace SimpleOfferwall\Network;

use SimpleOfferwall\Network\Dto\OfferListRequest;
use SimpleOfferwall\Network\Parsers\BitlabsOffersApiParser;
use SimpleOfferwall\Support\ClientContext;
use SimpleOfferwall\Support\ExternalIdentifier;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * BitLabs User-Based Offer API (offerwall_api mode) — https://developer.bitlabs.ai/reference/getoffersv2
 *
 *   GET https://api.bitlabs.ai/v2/client/offers                 offers for this user
 *   GET https://api.bitlabs.ai/v2/client/offers?offer_ids={id}  one offer, used at click time
 *
 * click_url belongs to one user (and carries their IP and user agent), so it is never saved.
 */
class BitlabsOffersAdapter extends AbstractAdapter
{
  public function getNetworkCode(): string
  {
    return 'bitlabs_offers';
  }

  public function getIntegrationMode(): string
  {
    return 'offerwall_api';
  }

  public function getDisplayName(): string
  {
    return 'BitLabs Offers API';
  }

  public function getOfferParser(): ?\SimpleOfferwall\Network\Parsers\OfferParserInterface
  {
    return new BitlabsOffersApiParser();
  }

  public function getAdminSettingsSchema(): array
  {
    return [
      self::field('api_token', 'App API token', 'secret', true),
      self::field('app_secret', 'App secret (verifies callbacks)', 'secret', true),
      self::field('offer_type', 'Offers to show', 'select', false, 'extra', ['options' => ['all', 'games', 'non_games']]),
      self::field('limit', 'Offers per request (limit)', 'number', false, 'extra'),
      BitlabsDefaults::rewardModeField(),
    ];
  }

  /** @return array[] canonical offer arrays */
  public function getOfferList(object $user, OfferListRequest $req): array
  {
    $params = ['limit' => (int) $this->extra('limit', max(20, $req->num))];
    $type = (string) $this->extra('offer_type', 'all');
    if ($type === 'games' || $type === 'non_games') {
      $params['is_game'] = $type === 'games' ? 'true' : 'false';
    }
    $data = $this->request($user, $params, $req->ip, $req->userAgent);
    $parser = $this->getOfferParser();
    return array_map(
      fn($o) => $parser->parseOffer($o, 0)->toArray(),
      array_values(array_filter((array) ($data['offers'] ?? []), fn($o) => is_array($o) && !empty($o['id']) && !empty($o['click_url'])))
    );
  }

  public function resolveClickUrl(object $user, object $offer, array $custom): ?string
  {
    $id = (int) $offer->network_offer_id;
    $data = $this->request($user, ['offer_ids' => (string) $id], ClientContext::ip(), ClientContext::userAgent());
    $find = function (string $list) use ($data, $id): array {
      foreach ((array) ($data[$list] ?? []) as $o) {
        if (is_array($o) && (int) ($o['id'] ?? 0) === $id) {
          return $o;
        }
      }
      return [];
    };
    // an offer the user already started has its own link to carry on
    $continue = (string) ($find('started_offers')['continue_url'] ?? '');
    if (preg_match('#^https?://#i', $continue)) {
      return $continue;
    }
    $url = (string) ($find('offers')['click_url'] ?? '');
    if (!preg_match('#^https?://#i', $url)) {
      throw new \RuntimeException(esc_html("BitLabs: offer {$id} is not available for this user"));
    }
    return BitlabsDefaults::tagUrl($url, 's4', 'custom_1', $custom['custom_1'] ?? null);
  }

  /** @return array the "data" object; throws on transport / HTTP / API errors */
  private function request(object $user, array $params, string $ip, string $userAgent): array
  {
    $params['client_user_agent'] = $userAgent;
    // documented as IPv4 only
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
      $params['client_ip'] = $ip;
    }
    $r = $this->http->get(BitlabsDefaults::API_BASE . 'offers', $params, BitlabsDefaults::headers((string) $this->credential('api_token', ''), ExternalIdentifier::forUser($user), $userAgent), 20);
    $data = $r['json']['data'] ?? null;
    if ($r['error'] || $r['status'] !== 200 || !is_array($data)) {
      throw new \RuntimeException(esc_html(trim('BitLabs offers API: ' . ($r['error'] ?: 'HTTP ' . $r['status'] . ' ' . (string) ($r['json']['error']['details']['msg'] ?? '')))));
    }
    return $data;
  }

  public function getDefaultWhitelistIps(): array
  {
    return BitlabsDefaults::WHITELIST;
  }

  /** PENDING is acknowledged but not credited; COMPLETED credits; RECONCILED reverses. */
  public function getDefaultPostbackMap(): ?array
  {
    return BitlabsDefaults::postbackMap(true);
  }

  public function getCallbackQueryTemplate(): ?string
  {
    return BitlabsDefaults::callbackQuery(true);
  }

  public function getSamplePostback(): array
  {
    return BitlabsDefaults::samplePostback(true);
  }
}
