<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Tests;

use DrevOps\EnvironmentDetector\Benchmarks\AbstractBenchmark;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Tests that the shared test setup clears the variables set on the host.
 */
#[CoversNothing]
final class HostEnvIsolationTest extends EnvironmentDetectorTestCase {

  public function testSetUpClearsEnvVars(): void {
    // BenchmarkEnvVarsTest keeps this list equal to the variables that the
    // source reads with getenv().
    $names = (new \ReflectionClassConstant(AbstractBenchmark::class, 'SIGNAL_ENV_VARS'))->getValue();
    $this->assertIsArray($names);
    $this->assertNotEmpty($names);

    foreach ($names as $name) {
      $this->assertIsString($name);
      self::envSet($name, 'host-env-isolation-test');
    }

    $this->setUp();

    $this->assertSame([], array_keys(getenv(), 'host-env-isolation-test', TRUE));
  }

  public function testSetUpClearsForwardedForHeader(): void {
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '192.168.1.1';

    try {
      $this->setUp();

      $this->assertArrayNotHasKey('HTTP_X_FORWARDED_FOR', $_SERVER);
    }
    finally {
      unset($_SERVER['HTTP_X_FORWARDED_FOR']);
    }
  }

}
