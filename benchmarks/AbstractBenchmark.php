<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Benchmarks;

use DrevOps\EnvironmentDetector\Environment;

/**
 * Base class for environment detector benchmarks.
 *
 * @package DrevOps\EnvironmentDetector\Benchmarks
 */
abstract class AbstractBenchmark {

  /**
   * Every env var the built-in platforms, stacks and contexts read.
   *
   * Some decide the active platform, the active stack or the environment type.
   * A CI runner exports its own, such as GITHUB_WORKFLOW on GitHub Actions.
   * Left set, they activate a second platform and make detection
   * non-deterministic, or collide with the benchmark scenario.
   *
   * Others, such as PLATFORM_ROUTES, only shape the settings that a platform
   * or stack applies. Left set, they change the work a scenario measures.
   *
   * Clearing these does not mask the container filesystem probes
   * (/.dockerenv, /proc/1/cgroup), so a scenario that depends on the stack
   * checks it with requireStack().
   *
   * @var string[]
   */
  protected const SIGNAL_ENV_VARS = [
    'CI',
    'container',
    'AH_SITE_ENVIRONMENT',
    'AH_SITE_GROUP',
    'CIRCLECI',
    'DOCKER',
    'DRUPAL_ACQUIA_SETTINGS_FILE',
    'DRUPAL_CONFIG_PATH',
    'DRUPAL_TMP_PATH',
    'DRUPAL_TMP_PATH_IS_SHARED',
    'ENVIRONMENT_PRODUCTION_BRANCH',
    'ENVIRONMENT_TYPE',
    'GITHUB_WORKFLOW',
    'GITLAB_CI',
    'IS_DDEV_PROJECT',
    'LAGOON_ENVIRONMENT_TYPE',
    'LAGOON_GIT_BRANCH',
    'LAGOON_GIT_SAFE_BRANCH',
    'LAGOON_KUBERNETES',
    'LAGOON_PROJECT',
    'LAGOON_ROUTES',
    'LANDO_INFO',
    'LOCALDEV_URL',
    'PANTHEON_ENVIRONMENT',
    'PLATFORM_BRANCH',
    'PLATFORM_ENVIRONMENT_TYPE',
    'PLATFORM_ROUTES',
    'SERVICE_HOSTS',
    'SKPR_ENV',
    'TUGBOAT_PREVIEW_ID',
  ];

  /**
   * Clear the ambient environment so a benchmark controls its own scenario.
   *
   * Run once per iteration before any scenario env vars are set, so the host's
   * platform and stack env vars never leak into the measurement.
   */
  protected function neutralizeEnvironment(): void {
    foreach (static::SIGNAL_ENV_VARS as $name) {
      putenv($name);
      unset($_ENV[$name], $_SERVER[$name]);
    }
  }

  /**
   * Fail the scenario when the host resolves a stack other than the expected.
   *
   * Container hosts resolve the container stack through filesystem probes
   * that no env var masks. Throwing makes PHPBench report the subject as
   * errored instead of recording a measurement of a different path.
   *
   * @param string $expected
   *   The ID of the stack the scenario measures.
   *
   * @throws \RuntimeException
   *   When the resolved stack differs from the expected one.
   */
  protected function requireStack(string $expected): void {
    $this->resetDetector();
    $actual = Environment::getActiveStack()?->id();
    $this->resetDetector();

    if ($actual !== $expected) {
      throw new \RuntimeException(sprintf('Benchmark scenario requires the "%s" stack, but this host resolves the "%s" stack.', $expected, $actual ?? 'none'));
    }
  }

  /**
   * Reset the detector and cached type so the next init() detects from scratch.
   *
   * Run at the start of every measured revolution; scenario env vars set for
   * the iteration are left intact so each revolution re-detects that scenario.
   */
  protected function resetDetector(): void {
    Environment::reset();
    putenv('ENVIRONMENT_TYPE');
    unset($_ENV['ENVIRONMENT_TYPE'], $_SERVER['ENVIRONMENT_TYPE']);
  }

}
