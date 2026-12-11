<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Tests\Fixtures;

use DrevOps\EnvironmentDetector\Stacks\AbstractStack;

/**
 * A minimal stack registered by class name.
 */
class FixtureStack extends AbstractStack {

  /**
   * {@inheritdoc}
   */
  public const ID = 'fixture_stack';

  /**
   * {@inheritdoc}
   */
  public function active(): bool {
    return getenv('FIXTURE_STACK') !== FALSE;
  }

}
