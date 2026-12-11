<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Tests\Fixtures;

use DrevOps\EnvironmentDetector\Environment;
use DrevOps\EnvironmentDetector\Platforms\AbstractPlatform;

/**
 * A minimal platform registered by class name.
 */
class FixturePlatform extends AbstractPlatform {

  /**
   * {@inheritdoc}
   */
  public const ID = 'fixture_platform';

  /**
   * {@inheritdoc}
   */
  public function active(): bool {
    return getenv('FIXTURE_PLATFORM') !== FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function type(): ?string {
    return Environment::STAGE;
  }

}
