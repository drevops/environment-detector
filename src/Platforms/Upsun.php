<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Platforms;

use DrevOps\EnvironmentDetector\Contexts\Drupal;
use DrevOps\EnvironmentDetector\Contexts\DrupalContextualizerInterface;
use DrevOps\EnvironmentDetector\Environment;

/**
 * Upsun hosting platform.
 *
 * Covers Upsun Flex and Upsun Fixed, which expose the same PLATFORM_* runtime
 * variables.
 *
 * @see https://developer.upsun.com/docs/development/variables/use-variables
 *
 * @package DrevOps\EnvironmentDetector\Platforms
 */
class Upsun extends AbstractPlatform implements DrupalContextualizerInterface {

  /**
   * {@inheritdoc}
   */
  public const ID = 'upsun';

  /**
   * The Git branch name that designates the development environment.
   */
  protected const DEVELOPMENT_BRANCH = 'develop';

  /**
   * {@inheritdoc}
   */
  public function active(): bool {
    return getenv('PLATFORM_ENVIRONMENT_TYPE') !== FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function type(): ?string {
    $env_type = getenv('PLATFORM_ENVIRONMENT_TYPE');

    if ($env_type === 'production') {
      return Environment::PRODUCTION;
    }

    if ($env_type === 'staging') {
      return Environment::STAGE;
    }

    // Beyond production and staging, an environment not typed 'development' is
    // not one of the persistent tiers, so it is an ephemeral preview. A
    // 'development' environment is narrowed to a tier by its deployed branch
    // below.
    if ($env_type !== 'development') {
      return Environment::PREVIEW;
    }

    $branch = (string) getenv('PLATFORM_BRANCH');

    if ($branch === 'main' || $branch === 'master') {
      return Environment::STAGE;
    }

    // Release and hotfix branches are cut for pre-production sign-off.
    if (str_starts_with($branch, 'release/') || str_starts_with($branch, 'hotfix/')) {
      return Environment::STAGE;
    }

    if ($branch === static::DEVELOPMENT_BRANCH) {
      return Environment::DEVELOPMENT;
    }

    // Any other branch is an ephemeral per-branch build - a preview.
    return Environment::PREVIEW;
  }

  /**
   * {@inheritdoc}
   *
   * @see https://developer.upsun.com/docs/routes
   */
  public function contextualizeDrupal(Drupal $context): void {
    $settings = &$context->settings;

    foreach ($this->routeHosts() as $host) {
      $pattern = preg_quote($host);

      // A wildcard route host matches exactly 1 extra subdomain label.
      if (str_starts_with($pattern, '\*\.')) {
        $pattern = '[^.]+' . substr($pattern, 2);
      }

      $settings['trusted_host_patterns'][] = '^' . $pattern . '$';
    }
  }

  /**
   * Get the unique hosts of the environment's routes.
   *
   * @return string[]
   *   The lowercase route hosts, or an empty array when PLATFORM_ROUTES is
   *   unset or is not base64-encoded JSON keyed by URL.
   */
  protected function routeHosts(): array {
    $routes = getenv('PLATFORM_ROUTES');

    if (!is_string($routes) || $routes === '') {
      return [];
    }

    $json = base64_decode($routes, TRUE);

    if ($json === FALSE) {
      return [];
    }

    $decoded = json_decode($json, TRUE);

    if (!is_array($decoded)) {
      return [];
    }

    $hosts = [];

    foreach (array_keys($decoded) as $url) {
      $host = parse_url((string) $url, PHP_URL_HOST);

      if (is_string($host) && $host !== '') {
        $hosts[] = strtolower($host);
      }
    }

    return array_values(array_unique($hosts));
  }

}
