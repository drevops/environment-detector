<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Tests;

use DrevOps\EnvironmentDetector\Benchmarks\AbstractBenchmark;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Tests the environment variables that the benchmarks clear.
 */
#[CoversNothing]
final class BenchmarkEnvVarsTest extends TestCase {

  public function testSignalEnvVarsMatchSource(): void {
    $names = [];
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../src', \FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
      $this->assertInstanceOf(\SplFileInfo::class, $file);
      preg_match_all("/getenv\('([^']+)'\)/", (string) file_get_contents($file->getPathname()), $matches);
      $names = array_merge($names, $matches[1]);
    }

    $listed = (new \ReflectionClassConstant(AbstractBenchmark::class, 'SIGNAL_ENV_VARS'))->getValue();

    $this->assertEqualsCanonicalizing(array_values(array_unique($names)), $listed);
  }

}
