<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Stacks;

use DrevOps\EnvironmentDetector\Contexts\Drupal;
use DrevOps\EnvironmentDetector\Contexts\DrupalContextualizerInterface;

/**
 * Container stack (generic containerisation).
 *
 * @package DrevOps\EnvironmentDetector\Stacks
 */
class Container extends AbstractStack implements DrupalContextualizerInterface {

  /**
   * {@inheritdoc}
   */
  public const ID = 'container';

  /**
   * Conventional internal service hostnames used across Docker Compose stacks.
   *
   * @var string[]
   */
  public const SERVICE_HOSTS = ['web', 'app', 'webserver', 'nginx', 'apache', 'apache2'];

  /**
   * Cached container probe results for the run, keyed by stack class.
   *
   * Keyed per class, so a subclass overriding detectContainer() never reads
   * or overwrites the result of another class.
   *
   * @var array<class-string,bool>
   */
  protected static array $cachedContainerProbes = [];

  /**
   * {@inheritdoc}
   */
  public function active(): bool {
    return $this->isContainer();
  }

  /**
   * Check whether the environment runs inside a container.
   *
   * @return bool
   *   TRUE if running inside a container, FALSE otherwise.
   */
  public function isContainer(): bool {
    // Containerisation is fixed for the process lifetime, so the probe result
    // is cached. A subclass overriding isContainer() bypasses the cache.
    return self::$cachedContainerProbes[static::class] ??= $this->detectContainer();
  }

  /**
   * Reset the cached container probes so the next detection re-runs them.
   */
  public static function resetCache(): void {
    self::$cachedContainerProbes = [];
  }

  /**
   * Probe the host for the signals that indicate a container.
   *
   * @return bool
   *   TRUE if running inside a container, FALSE otherwise.
   */
  protected function detectContainer(): bool {
    // No single marker reliably proves containerisation across runtimes, so
    // several independent signals are probed in turn until one matches.
    if (getenv('DOCKER') !== FALSE) {
      return TRUE;
    }

    if (getenv('container') !== FALSE) {
      return TRUE;
    }

    // @codeCoverageIgnoreStart
    if (file_exists('/.dockerenv') || file_exists('/.dockerinit')) {
      return TRUE;
    }

    $cgroup = '';
    if (is_readable('/proc/1/cgroup')) {
      $content = file_get_contents('/proc/1/cgroup');
      $cgroup = is_string($content) ? $content : '';
    }
    // @codeCoverageIgnoreEnd
    return str_contains($cgroup, 'docker') || str_contains($cgroup, 'kubepods');
  }

  /**
   * {@inheritdoc}
   */
  public function contextualizeDrupal(Drupal $context): void {
    $settings = &$context->settings;

    $hosts = static::SERVICE_HOSTS;

    // SERVICE_HOSTS adds comma-separated hosts to the built-in allowlist.
    $extra = getenv('SERVICE_HOSTS');
    if (is_string($extra)) {
      foreach (explode(',', $extra) as $host) {
        $host = trim($host);

        if ($host !== '') {
          $hosts[] = $host;
        }
      }
    }

    // Escape each host, so a regex metacharacter cannot widen the
    // security-sensitive trusted_host_patterns match.
    $hosts = array_map(static fn(string $host): string => preg_quote($host, '#'), $hosts);
    $settings['trusted_host_patterns'][] = '^(' . implode('|', array_unique($hosts)) . ')$';

    // Reduce LOCALDEV_URL to its host, since Drupal's trusted-host check never
    // matches a port, path or credentials.
    $url = getenv('LOCALDEV_URL');
    if (is_string($url) && $url !== '') {
      $host = parse_url($url, PHP_URL_HOST);

      if (!is_string($host) || $host === '') {
        // A bare host with no scheme parses as a path, so retry with one.
        $host = parse_url('http://' . ltrim($url, '/'), PHP_URL_HOST);
      }

      if (is_string($host) && $host !== '') {
        $settings['trusted_host_patterns'][] = '^' . preg_quote($host, '#') . '$';
      }
    }
  }

}
