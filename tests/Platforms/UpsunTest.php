<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Tests\Platforms;

use DrevOps\EnvironmentDetector\Contexts\Drupal;
use DrevOps\EnvironmentDetector\Environment;
use DrevOps\EnvironmentDetector\Platforms\Upsun;
use DrevOps\EnvironmentDetector\Tests\Fixtures\NotDrupalContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Upsun::class)]
#[CoversClass(Environment::class)]
final class UpsunTest extends PlatformTestCase {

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

  public function testContextualizeNonDrupalIsNoop(): void {
    // A non-Drupal context maps to no per-context method, so nothing happens.
    (new Upsun())->contextualize(new NotDrupalContext());

    $this->expectNotToPerformAssertions();
  }

  #[DataProvider('dataProviderContextualizeDrupal')]
  public function testContextualizeDrupal(?string $routes, array $settings, array $expected): void {
    if ($routes !== NULL) {
      self::envSet('PLATFORM_ROUTES', $routes);
    }

    $config = [];
    $context = new Drupal($settings, $config);
    (new Upsun())->contextualize($context);

    $this->assertSame($expected, $settings);
    $this->assertSame([], $config);
  }

  public static function dataProviderContextualizeDrupal(): \Iterator {
    yield 'routes unset' => [NULL, [], []];
    yield 'routes empty' => ['', [], []];
    yield 'routes not base64' => ['!!!', [], []];
    yield 'routes not json' => [base64_encode('not json'), [], []];
    yield 'routes json scalar' => [base64_encode('"https://www.example.com/"'), [], []];
    yield 'routes json list' => [self::routes(['https://www.example.com/']), [], []];
    yield 'route key without host' => [self::routes(['not a url' => []]), [], []];
    yield 'single route' => [
      self::routes(['https://www.example.com/' => ['type' => 'upstream']]),
      [],
      ['trusted_host_patterns' => ['^www\.example\.com$']],
    ];
    yield 'multiple routes deduplicated by host and case' => [
      self::routes([
        'https://www.example.com/' => ['type' => 'upstream'],
        'http://www.example.com/' => ['type' => 'redirect'],
        'https://Example.com/' => ['type' => 'redirect'],
        'https://main-abc123.us-2.platformsh.site/' => ['type' => 'upstream'],
      ]),
      [],
      [
        'trusted_host_patterns' => [
          '^www\.example\.com$',
          '^example\.com$',
          '^main\-abc123\.us\-2\.platformsh\.site$',
        ],
      ],
    ];
    yield 'wildcard route' => [
      self::routes(['https://*.example.com/' => ['type' => 'upstream']]),
      [],
      ['trusted_host_patterns' => ['^[^.]+\.example\.com$']],
    ];
    yield 'existing patterns kept' => [
      self::routes(['https://www.example.com/' => ['type' => 'upstream']]),
      ['trusted_host_patterns' => ['^localhost$']],
      ['trusted_host_patterns' => ['^localhost$', '^www\.example\.com$']],
    ];
  }

  /**
   * Encode routes the way PLATFORM_ROUTES carries them.
   *
   * @param array<int|string,mixed> $routes
   *   The routes, keyed by URL.
   *
   * @return string
   *   The base64-encoded JSON routes.
   */
  protected static function routes(array $routes): string {
    return base64_encode((string) json_encode($routes));
  }

}
