<?php

namespace SimpleOfferwall\Network;

use SimpleOfferwall\Support\ExternalIdentifier;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Base for hosted-offerwall networks (iframe / redirect mode, §9.2): one card per network,
 * the URL is built from an admin-editable template with {app_id} and {external_identifier}.
 */
abstract class IframeAdapter extends AbstractAdapter
{
  abstract protected function defaultUrlTemplate(): string;

  public function getIntegrationMode(): string
  {
    return 'iframe';
  }

  public function getAdminSettingsSchema(): array
  {
    return [
      self::field('app_id', 'App ID / Offerwall ID', 'text', true),
      self::field('secret', 'Placement secret (postback hash)', 'secret', true),
      self::field('url_template', 'Offerwall URL template ({app_id}, {external_identifier})', 'text', false, 'extra', ['placeholder' => $this->defaultUrlTemplate()]),
      self::field('open_mode', 'Open mode', 'select', false, 'extra', ['options' => ['iframe', 'new_tab']]),
      self::field('sandbox_flags', 'iframe sandbox flags', 'text', false, 'extra', ['placeholder' => 'allow-scripts allow-same-origin allow-popups allow-forms']),
      self::field('description', 'Card description', 'text', false, 'extra'),
      self::field('logo_url', 'Card logo URL', 'text', false, 'extra'),
    ];
  }

  public function buildOfferwallUrl(object $user, array $opts = []): string
  {
    $tpl = (string) $this->extra('url_template', $this->defaultUrlTemplate());
    return strtr($tpl, [
      '{app_id}' => rawurlencode((string) $this->credential('app_id', '')),
      '{external_identifier}' => rawurlencode(ExternalIdentifier::forUser($user)),
    ]);
  }
}
