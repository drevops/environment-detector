<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Platforms;

use DrevOps\EnvironmentDetector\Contexts\Drupal;
use DrevOps\EnvironmentDetector\Contexts\DrupalContextualizerInterface;
use DrevOps\EnvironmentDetector\Environment;
use Skpr\SkprConfig;

/**
 * Skpr hosting platform.
 *
 * @package DrevOps\EnvironmentDetector\Platforms
 */
class Skpr extends AbstractPlatform implements DrupalContextualizerInterface {

  /**
   * {@inheritdoc}
   */
  public const ID = 'skpr';

  /**
   * Constructs a Skpr platform.
   *
   * @param string $dataDirectory
   *   Directory holding the Skpr 'config.json', 'hostnames.json' and
   *   'ip-ranges.json' files.
   */
  public function __construct(protected string $dataDirectory = '/etc/skpr/data') {
  }

  /**
   * {@inheritdoc}
   */
  public function active(): bool {
    return getenv('SKPR_ENV') !== FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function type(): ?string {
    // Any other value is an environment with an arbitrary name, which is
    // ephemeral by nature - a preview.
    return match (getenv('SKPR_ENV')) {
      'dev' => Environment::DEVELOPMENT,
      'stg' => Environment::STAGE,
      'prod' => Environment::PRODUCTION,
      default => Environment::PREVIEW,
    };
  }

  /**
   * {@inheritdoc}
   *
   * @see https://docs.skpr.io/integrations/drupal
   */
  public function contextualizeDrupal(Drupal $context): void {
    // The 'skpr/config' package is optional, and only Drupal defines
    // DRUPAL_ROOT.
    if (!class_exists(SkprConfig::class) || !defined('DRUPAL_ROOT')) {
      return;
    }

    $settings = &$context->settings;

    $skpr = SkprConfig::create()->load($this->dataDirectory . '/config.json');

    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_temp_path'] = $skpr->get('mount.temporary') ?: '/tmp';
    $settings['file_private_path'] = $skpr->get('mount.private') ?: 'sites/default/files/private';
    $settings['php_storage']['twig'] = [
      'directory' => ($skpr->get('mount.local') ?: DRUPAL_ROOT . '/..') . '/.php',
    ];

    $settings['trusted_host_patterns'][] = '^127\.0\.0\.1$';
    foreach ($skpr->hostNames($this->dataDirectory . '/hostnames.json') as $hostname) {
      $settings['trusted_host_patterns'][] = '^' . preg_quote($hostname, '#') . '$';
    }

    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
      $settings['reverse_proxy'] = TRUE;
      $settings['reverse_proxy_proto_header'] = 'HTTP_CLOUDFRONT_FORWARDED_PROTO';
      $settings['reverse_proxy_port_header'] = 'SERVER_PORT';
      $settings['reverse_proxy_addresses'] = $skpr->ipRanges($this->dataDirectory . '/ip-ranges.json');
    }
  }

}
