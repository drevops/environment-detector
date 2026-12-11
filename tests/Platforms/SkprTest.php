<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Tests\Platforms;

use DrevOps\EnvironmentDetector\Contexts\Drupal;
use DrevOps\EnvironmentDetector\Environment;
use DrevOps\EnvironmentDetector\Platforms\Skpr;
use DrevOps\EnvironmentDetector\Tests\Fixtures\NotDrupalContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

#[CoversClass(Skpr::class)]
#[CoversClass(Environment::class)]
final class SkprTest extends PlatformTestCase {

  public static function dataProviderActive(): \Iterator|array {
    yield [fn(): null => NULL, FALSE];
    yield [fn() => self::envSet('SKPR_ENV', 'dev'), TRUE];
    yield [fn() => self::envSet('OTHER_VAR', 'value'), FALSE];
  }

  public static function dataProviderType(): \Iterator|array {
    yield 'no vars' => [
      fn(): null => NULL,
      NULL,
    ];
    yield 'dev env' => [
      fn() => self::envSet('SKPR_ENV', 'dev'),
      Environment::DEVELOPMENT,
    ];
    yield 'stg env' => [
      fn() => self::envSet('SKPR_ENV', 'stg'),
      Environment::STAGE,
    ];
    yield 'prod env' => [
      fn() => self::envSet('SKPR_ENV', 'prod'),
      Environment::PRODUCTION,
    ];
    yield 'unrecognized env' => [
      fn() => self::envSet('SKPR_ENV', 'custom'),
      Environment::PREVIEW,
    ];
  }

  public function testContextualizeNonDrupalIsNoop(): void {
    // A non-Drupal context maps to no per-context method, so nothing happens.
    (new Skpr())->contextualize(new NotDrupalContext());

    $this->expectNotToPerformAssertions();
  }

  #[RunInSeparateProcess]
  #[PreserveGlobalState(FALSE)]
  public function testContextualizeDrupalOutsideDrupalIsNoop(): void {
    $this->assertFalse(defined('DRUPAL_ROOT'));

    $settings = [];
    $config = [];
    (new Skpr(self::fixtureDirectory('data')))->contextualize(new Drupal($settings, $config));

    $this->assertSame([], $settings);
    $this->assertSame([], $config);
  }

  #[DataProvider('dataProviderContextualizeDrupal')]
  public function testContextualizeDrupal(string $data_directory, ?string $forwarded_for, array $expected): void {
    if (!defined('DRUPAL_ROOT')) {
      define('DRUPAL_ROOT', '/app/web');
    }

    if ($forwarded_for !== NULL) {
      $_SERVER['HTTP_X_FORWARDED_FOR'] = $forwarded_for;
    }

    try {
      $settings = [];
      $config = [];
      (new Skpr($data_directory))->contextualize(new Drupal($settings, $config));

      $this->assertEquals($expected, $settings);
      $this->assertSame([], $config);
    }
    finally {
      // Run cleanup even when an assertion fails, so the $_SERVER override
      // cannot leak into later tests.
      unset($_SERVER['HTTP_X_FORWARDED_FOR']);
    }
  }

  public static function dataProviderContextualizeDrupal(): \Iterator {
    $fallback = [
      'file_public_path' => 'sites/default/files',
      'file_temp_path' => '/tmp',
      'file_private_path' => 'sites/default/files/private',
      'php_storage' => [
        'twig' => [
          'directory' => '/app/web/../.php',
        ],
      ],
      'trusted_host_patterns' => [
        '^127\.0\.0\.1$',
      ],
    ];
    $configured = [
      'file_public_path' => 'sites/default/files',
      'file_temp_path' => '/mnt/temporary',
      'file_private_path' => '/mnt/private',
      'php_storage' => [
        'twig' => [
          'directory' => '/mnt/local/.php',
        ],
      ],
      'trusted_host_patterns' => [
        '^127\.0\.0\.1$',
        '^test\-project\-dev\.skpr\.dev$',
        '^example\.com$',
        '^www\.example\.com$',
      ],
    ];
    $reverse_proxy = [
      'reverse_proxy' => TRUE,
      'reverse_proxy_proto_header' => 'HTTP_CLOUDFRONT_FORWARDED_PROTO',
      'reverse_proxy_port_header' => 'SERVER_PORT',
    ];

    yield 'no data files' => [
      self::fixtureDirectory('missing'),
      NULL,
      $fallback,
    ];
    yield 'no data files, reverse proxy' => [
      self::fixtureDirectory('missing'),
      '192.168.1.1',
      $fallback + $reverse_proxy + ['reverse_proxy_addresses' => []],
    ];
    yield 'data files' => [
      self::fixtureDirectory('data'),
      NULL,
      $configured,
    ];
    yield 'data files, reverse proxy' => [
      self::fixtureDirectory('data'),
      '192.168.1.1',
      $configured + $reverse_proxy + ['reverse_proxy_addresses' => ['127.0.0.1', '10.0.0.0/8']],
    ];
    yield 'data files, empty forwarded-for header' => [
      self::fixtureDirectory('data'),
      '',
      $configured,
    ];
  }

  protected static function fixtureDirectory(string $name): string {
    return dirname(__DIR__) . '/fixtures/skpr/' . $name;
  }

}
