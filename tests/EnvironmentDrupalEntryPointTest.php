<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Tests;

use DrevOps\EnvironmentDetector\Contexts\ContextInterface;
use DrevOps\EnvironmentDetector\Contexts\Drupal;
use DrevOps\EnvironmentDetector\Environment;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversNothing]
final class EnvironmentDrupalEntryPointTest extends EnvironmentDetectorTestCase {

  public function testEntryPointActivatesDrupalContext(): void {
    // Pin the container stack so the applied settings are host-independent.
    self::envSet('DOCKER', 'TRUE');

    $settings = ['hash_salt' => 'abc'];
    $config = [];

    require __DIR__ . '/../environment.drupal.php';

    // The entry point wires the site's $settings into an active Drupal context,
    // so detection writes back the type, the universal loopback set, and the
    // active stack's settings end to end.
    $this->assertSame('drupal', Environment::getActiveContext()?->id());
    $this->assertSame([
      'hash_salt' => 'abc',
      'environment' => Environment::LOCAL,
      'trusted_host_patterns' => [
        '^localhost$',
        '^127\.0\.0\.1$',
        '^(web|app|webserver|nginx|apache|apache2)$',
      ],
    ], $settings);
  }

  /**
   * Tests the entry point with site settings that carry no Drupal signal.
   *
   * @param array<string, mixed> $settings
   *   The site settings defined before the entry point is required.
   */
  #[DataProvider('dataProviderEntryPointWithoutDrupalSignal')]
  public function testEntryPointWithoutDrupalSignal(array $settings): void {
    $expected = $settings;
    $config = [];

    require __DIR__ . '/../environment.drupal.php';

    // Drupal::active() reads hash_salt, so an entry point required before
    // hash_salt is set leaves the context inactive and writes nothing.
    $this->assertNotInstanceOf(ContextInterface::class, Environment::getActiveContext());
    $this->assertSame($expected, $settings);
  }

  /**
   * Provides site settings that carry no Drupal signal.
   *
   * @return \Iterator<string, array{array<string, mixed>}>
   *   The data provider cases.
   */
  public static function dataProviderEntryPointWithoutDrupalSignal(): \Iterator {
    yield 'no settings' => [[]];
    yield 'hash_salt not set' => [['file_public_path' => 'sites/default/files']];
    yield 'hash_salt empty' => [['hash_salt' => '']];
  }

  public function testEntryPointAfterInitIsNoop(): void {
    $settings = ['hash_salt' => 'abc'];
    $config = [];

    Environment::init(fallback: Environment::STAGE);

    require __DIR__ . '/../environment.drupal.php';

    // The first init() registered the built-in Drupal context without the
    // site's arrays, so the entry point's init() call does nothing.
    $this->assertNotInstanceOf(ContextInterface::class, Environment::getActiveContext());
    $this->assertSame(['hash_salt' => 'abc'], $settings);
  }

  public function testExpandedEntryPointWithFallbackAndPlatform(): void {
    // Pin the container stack so the applied settings are host-independent.
    self::envSet('DOCKER', 'TRUE');

    $settings = ['hash_salt' => 'abc'];
    $config = [];

    $platform = $this->mockPlatform(type: NULL, contextualize: function (ContextInterface $context): void {
      if ($context instanceof Drupal) {
        $context->settings['custom_platform_setting'] = 'value';
      }
    });

    Environment::init(fallback: Environment::STAGE, platforms: [$platform], contexts: [new Drupal($settings, $config)]);

    $this->assertSame('drupal', Environment::getActiveContext()?->id());
    $this->assertSame([
      'hash_salt' => 'abc',
      'environment' => Environment::STAGE,
      'trusted_host_patterns' => [
        '^localhost$',
        '^127\.0\.0\.1$',
        '^(web|app|webserver|nginx|apache|apache2)$',
      ],
      'custom_platform_setting' => 'value',
    ], $settings);
  }

}
