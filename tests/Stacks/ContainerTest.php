<?php

declare(strict_types=1);

namespace DrevOps\EnvironmentDetector\Tests\Stacks;

use DrevOps\EnvironmentDetector\Contexts\Drupal;
use DrevOps\EnvironmentDetector\Environment;
use DrevOps\EnvironmentDetector\Stacks\Container;
use DrevOps\EnvironmentDetector\Tests\Fixtures\NotDrupalContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Container::class)]
#[CoversClass(Environment::class)]
final class ContainerTest extends StackTestCase {

  public static function dataProviderActive(): \Iterator|array {
    yield [fn(): null => NULL, FALSE];
    yield [fn() => self::envSet('DOCKER', 'TRUE'), TRUE];
    yield [fn() => self::envSet('container', 'TRUE'), TRUE];
    // A specific container's marker activates that stack (DDEV, Lando), not
    // the generic container.
    yield [fn() => self::envSet('IS_DDEV_PROJECT', 'TRUE'), FALSE];
    yield [fn() => self::envSet('LANDO_INFO', 'TRUE'), FALSE];
    // A more specific container takes precedence over the generic one.
    yield [
      function (): void {
          self::envSet('DOCKER', 'TRUE');
          self::envSet('IS_DDEV_PROJECT', 'TRUE');
      }, FALSE,
    ];
  }

  public function testCoexistsWithPlatform(): void {
    self::envSet('DOCKER', 'TRUE');
    self::envSet('AH_SITE_ENVIRONMENT', 'prod');

    Environment::init(contextualize: FALSE);

    // The platform decides the type; the container as an inner stack never
    // collides.
    $this->assertSame('acquia', Environment::getActivePlatform()?->id());
    $this->assertSame(Environment::PRODUCTION, getenv('ENVIRONMENT_TYPE'));

    $this->assertSame('container', Environment::getActiveStack()?->id());
  }

  #[DataProvider('dataProviderProbeCacheIsPerClass')]
  public function testProbeCacheIsPerClass(bool $subclass_first): void {
    $host = (new Container())->isContainer();
    Container::resetCache();

    // The subclass probe returns the opposite of the host, so a shared cache
    // slot would make one of the 2 results wrong.
    $subclass = new class(!$host) extends Container {

      public function __construct(
        protected bool $probe,
      ) {
      }

      protected function detectContainer(): bool {
        return $this->probe;
      }

    };

    if ($subclass_first) {
      $this->assertSame(!$host, $subclass->isContainer());
      $this->assertSame($host, (new Container())->isContainer());
    }
    else {
      $this->assertSame($host, (new Container())->isContainer());
      $this->assertSame(!$host, $subclass->isContainer());
    }
  }

  public static function dataProviderProbeCacheIsPerClass(): \Iterator {
    yield 'subclass probes first' => [TRUE];
    yield 'container probes first' => [FALSE];
  }

  public function testContextualizeNonDrupalIsNoop(): void {
    // A non-Drupal context maps to no per-context method, so nothing happens.
    (new Container())->contextualize(new NotDrupalContext());

    $this->expectNotToPerformAssertions();
  }

  #[DataProvider('dataProviderContextualizeDrupal')]
  public function testContextualizeDrupal(callable $before, array $expected): void {
    $before();

    $settings = [];
    $config = [];
    $context = new Drupal($settings, $config);
    (new Container())->contextualize($context);

    $this->assertEquals($expected, $settings);
    $this->assertSame([], $config);
  }

  public static function dataProviderContextualizeDrupal(): \Iterator {
    // The built-in service-host allowlist is always added.
    yield 'allowlist only' => [
      fn(): null => NULL,
      [
        'trusted_host_patterns' => [
          '^(web|app|webserver|nginx|apache|apache2)$',
        ],
      ],
    ];
    yield 'with localdev url' => [
      fn() => self::envSet('LOCALDEV_URL', 'https://example-site.docker.amazee.io'),
      [
        'trusted_host_patterns' => [
          '^(web|app|webserver|nginx|apache|apache2)$',
          '^example\-site\.docker\.amazee\.io$',
        ],
      ],
    ];
    yield 'bare host localdev url' => [
      fn() => self::envSet('LOCALDEV_URL', 'mysite.local'),
      [
        'trusted_host_patterns' => [
          '^(web|app|webserver|nginx|apache|apache2)$',
          '^mysite\.local$',
        ],
      ],
    ];
    // A port and path are stripped down to the host.
    yield 'localdev url with port and path' => [
      fn() => self::envSet('LOCALDEV_URL', 'https://example-site.docker.amazee.io:8080/subpath'),
      [
        'trusted_host_patterns' => [
          '^(web|app|webserver|nginx|apache|apache2)$',
          '^example\-site\.docker\.amazee\.io$',
        ],
      ],
    ];
    yield 'single custom service host' => [
      fn() => self::envSet('SERVICE_HOSTS', 'php'),
      [
        'trusted_host_patterns' => [
          '^(web|app|webserver|nginx|apache|apache2|php)$',
        ],
      ],
    ];
    yield 'multiple custom service hosts' => [
      fn() => self::envSet('SERVICE_HOSTS', 'php,cli'),
      [
        'trusted_host_patterns' => [
          '^(web|app|webserver|nginx|apache|apache2|php|cli)$',
        ],
      ],
    ];
    // Surrounding whitespace is trimmed and blank entries are dropped.
    yield 'whitespace and blank service hosts' => [
      fn() => self::envSet('SERVICE_HOSTS', ' php , , cli ,'),
      [
        'trusted_host_patterns' => [
          '^(web|app|webserver|nginx|apache|apache2|php|cli)$',
        ],
      ],
    ];
    // A regex metacharacter in a custom host is escaped, so the dot stays
    // literal and cannot widen the trusted-host match.
    yield 'custom service host is regex-escaped' => [
      fn() => self::envSet('SERVICE_HOSTS', 'php.internal'),
      [
        'trusted_host_patterns' => [
          '^(web|app|webserver|nginx|apache|apache2|php\.internal)$',
        ],
      ],
    ];
    // A custom host duplicating a built-in is emitted only once.
    yield 'duplicate built-in service host' => [
      fn() => self::envSet('SERVICE_HOSTS', 'web,php'),
      [
        'trusted_host_patterns' => [
          '^(web|app|webserver|nginx|apache|apache2|php)$',
        ],
      ],
    ];
    // Extended allowlist and the LOCALDEV_URL host coexist, allowlist first.
    yield 'custom service host with localdev url' => [
      function (): void {
          self::envSet('SERVICE_HOSTS', 'php');
          self::envSet('LOCALDEV_URL', 'https://mysite.local');
      },
      [
        'trusted_host_patterns' => [
          '^(web|app|webserver|nginx|apache|apache2|php)$',
          '^mysite\.local$',
        ],
      ],
    ];
  }

}
