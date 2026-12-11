<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Tests\Platforms;

use DrevOps\EnvironmentDetector\Environment;
use DrevOps\EnvironmentDetector\Platforms\PlatformSh;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PlatformSh::class)]
#[CoversClass(Environment::class)]
final class PlatformShTest extends PlatformTestCase {

  public static function dataProviderActive(): \Iterator|array {
    yield [fn(): null => NULL, FALSE];
    yield [fn() => self::envSet('PLATFORM_ENVIRONMENT_TYPE', 'development'), TRUE];
  }

  public static function dataProviderType(): \Iterator|array {
    yield [
      fn(): null => NULL,
      NULL,
    ];
    yield [
      fn() => self::envSetMultiple([
        'PLATFORM_ENVIRONMENT_TYPE' => 'development',
        'PLATFORM_BRANCH' => 'develop',
      ]),
      Environment::DEVELOPMENT,
      function ($test): void {
          $test->assertTrue(Environment::isDev());
      },
    ];
    yield [
      fn() => self::envSetMultiple([
        'PLATFORM_ENVIRONMENT_TYPE' => 'development',
        'PLATFORM_BRANCH' => 'feature/foo',
      ]),
      Environment::PREVIEW,
      function ($test): void {
          $test->assertTrue(Environment::isPreview());
      },
    ];
    foreach (['main', 'master', 'release/123', 'hotfix/123'] as $branch) {
      yield [
        fn() => self::envSetMultiple([
          'PLATFORM_ENVIRONMENT_TYPE' => 'development',
          'PLATFORM_BRANCH' => $branch,
        ]),
        Environment::STAGE,
        function ($test): void {
            $test->assertTrue(Environment::isStage());
            $test->assertFalse(Environment::isPreview());
        },
      ];
    }
    foreach (['release', 'hotfix', 'feature/main'] as $branch) {
      yield [
        fn() => self::envSetMultiple([
          'PLATFORM_ENVIRONMENT_TYPE' => 'development',
          'PLATFORM_BRANCH' => $branch,
        ]),
        Environment::PREVIEW,
      ];
    }
    yield [
      fn() => self::envSetMultiple([
        'PLATFORM_ENVIRONMENT_TYPE' => 'staging',
        'PLATFORM_BRANCH' => 'develop',
      ]),
      Environment::STAGE,
    ];
    yield [
      fn() => self::envSetMultiple([
        'PLATFORM_ENVIRONMENT_TYPE' => 'production',
        'PLATFORM_BRANCH' => 'feature/foo',
      ]),
      Environment::PRODUCTION,
    ];
    yield [
      fn() => self::envSet('PLATFORM_ENVIRONMENT_TYPE', 'development'),
      Environment::PREVIEW,
      function ($test): void {
          $test->assertTrue(Environment::isPreview());
      },
    ];
    yield [
      fn() => self::envSet('PLATFORM_ENVIRONMENT_TYPE', 'staging'),
      Environment::STAGE,
      function ($test): void {
          $test->assertTrue(Environment::isStage());
      },
    ];
    yield [
      fn() => self::envSet('PLATFORM_ENVIRONMENT_TYPE', 'production'),
      Environment::PRODUCTION,
      function ($test): void {
          $test->assertTrue(Environment::isProd());
      },
    ];
    yield [
      fn() => self::envSet('PLATFORM_ENVIRONMENT_TYPE', 'qa'),
      Environment::PREVIEW,
      function ($test): void {
          $test->assertTrue(Environment::isPreview());
      },
    ];
  }

}
