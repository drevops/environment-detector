<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Platforms;

use DrevOps\EnvironmentDetector\Environment;

/**
 * Platform.sh hosting platform.
 *
 * @package DrevOps\EnvironmentDetector\Platforms
 */
class PlatformSh extends AbstractPlatform {

  /**
   * {@inheritdoc}
   */
  public const ID = 'platformsh';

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
    // below, with the same rules as Lagoon.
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

}
