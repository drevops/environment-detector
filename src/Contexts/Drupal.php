<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Contexts;

/**
 * Drupal application context.
 *
 * Holds the site's $settings and $config by reference, so contextualization
 * writes to the arrays Drupal reads back, not to a separate global copy. The
 * constructor takes the site's own variables.
 *
 * @package DrevOps\EnvironmentDetector\Contexts
 */
class Drupal extends AbstractContext {

  /**
   * {@inheritdoc}
   */
  public const ID = 'drupal';

  /**
   * The site's settings, held by reference.
   *
   * Values are intentionally untyped: a Drupal settings array is a
   * heterogeneous bag of strings, booleans, and nested arrays.
   */
  public array $settings;

  /**
   * The site's config, held by reference.
   */
  public array $config;

  /**
   * Constructor.
   *
   * @param array $settings
   *   The site's settings array, bound by reference.
   * @param array $config
   *   The site's config array, bound by reference.
   */
  public function __construct(array &$settings = [], array &$config = []) {
    $this->settings = &$settings;
    $this->config = &$config;
  }

  /**
   * {@inheritdoc}
   */
  public function active(): bool {
    // A populated hash_salt (settings.php) or a site UUID (installed config)
    // only exist once Drupal has bootstrapped, so either one signals Drupal.
    return !empty($this->settings['hash_salt']) || !empty($this->config['system.site']['uuid']);
  }

  /**
   * {@inheritdoc}
   */
  public function contextualize(): void {
    $this->settings['environment'] = getenv('ENVIRONMENT_TYPE');

    // Loopback hosts are reachable on every stack, so the context adds them
    // instead of a single stack.
    $this->settings['trusted_host_patterns'][] = '^localhost$';
    $this->settings['trusted_host_patterns'][] = '^127\.0\.0\.1$';
  }

}
