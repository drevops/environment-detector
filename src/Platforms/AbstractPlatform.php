<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Platforms;

use DrevOps\EnvironmentDetector\DispatchesContextualizationTrait;
use DrevOps\EnvironmentDetector\Environment;

/**
 * Abstract platform.
 *
 * All platforms should extend this class.
 *
 * @package DrevOps\EnvironmentDetector\Platforms
 */
abstract class AbstractPlatform implements PlatformInterface {

  use DispatchesContextualizationTrait;

  /**
   * Platform ID. Platforms should override this constant.
   */
  public const ID = 'undefined';

  /**
   * The Git branch name that designates the development environment.
   */
  protected const DEVELOPMENT_BRANCH = 'develop';

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return static::ID;
  }

  /**
   * Resolves the type of a non-production environment from its Git branch.
   *
   * @param string $branch
   *   The deployed Git branch, or an empty string when it is unknown.
   *
   * @return string
   *   'stage' for 'main', 'master', 'release/*' and 'hotfix/*', 'development'
   *   for the development branch, and 'preview' for any other branch.
   */
  protected function typeFromBranch(string $branch): string {
    // Checked first, so an overridden development branch wins over the stage
    // branch names.
    if ($branch === static::DEVELOPMENT_BRANCH) {
      return Environment::DEVELOPMENT;
    }

    if ($branch === 'main' || $branch === 'master') {
      return Environment::STAGE;
    }

    // Release and hotfix branches are cut for pre-production sign-off.
    if (str_starts_with($branch, 'release/') || str_starts_with($branch, 'hotfix/')) {
      return Environment::STAGE;
    }

    // Any other branch is an ephemeral per-branch build - a preview.
    return Environment::PREVIEW;
  }

}
