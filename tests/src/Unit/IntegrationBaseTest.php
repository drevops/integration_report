<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit;

use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\Component\Plugin\Definition\PluginDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Builder\IntegrationBuilder;
use Drupal\integration_report\IntegrationBase;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\Step\CallbackStep;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for IntegrationBase.
 *
 * @covers \Drupal\integration_report\IntegrationBase
 *
 * @group integration_report
 */
#[Group('integration_report')]
class IntegrationBaseTest extends UnitTestCase {

  /**
   * Test that the accessors read the plugin definition.
   *
   * @param array<string, mixed> $definition
   *   The plugin definition.
   * @param string $method
   *   The accessor.
   * @param mixed $expected
   *   The expected value.
   */
  #[DataProvider('dataProviderDefinitionAccessors')]
  public function testDefinitionAccessors(array $definition, string $method, mixed $expected): void {
    $integration = new TestIntegration([], 'test_integration', $definition);

    $this->assertSame($expected, $integration->{$method}());
  }

  /**
   * Data provider for testDefinitionAccessors().
   *
   * @return array<string, array<int, mixed>>
   *   The definition, the accessor and the expected value.
   */
  public static function dataProviderDefinitionAccessors(): array {
    $label = new TranslatableMarkup('Label');
    $description = new TranslatableMarkup('Description');

    return [
      'label' => [['label' => $label], 'label', $label],
      'label missing' => [[], 'label', ''],
      'label not text' => [['label' => 123], 'label', ''],
      'description' => [['description' => $description], 'getDescription', $description],
      'description NULL' => [['description' => NULL], 'getDescription', ''],
      'description missing' => [[], 'getDescription', ''],
      'libraries' => [['libraries' => ['my_module/integration']], 'getLibraries', ['my_module/integration']],
      'libraries missing' => [[], 'getLibraries', []],
      'libraries not an array' => [['libraries' => 'my_module/integration'], 'getLibraries', []],
      'libraries with non-strings' => [['libraries' => ['my_module/a', 5, NULL, 'my_module/b']], 'getLibraries', ['my_module/a', 'my_module/b']],
      'https TRUE' => [['https' => TRUE], 'usesHttps', TRUE],
      'https FALSE' => [['https' => FALSE], 'usesHttps', FALSE],
      'https NULL' => [['https' => NULL], 'usesHttps', NULL],
      'https missing' => [[], 'usesHttps', NULL],
      'https not a bool' => [['https' => 1], 'usesHttps', NULL],
    ];
  }

  /**
   * Test the defaults of the overridable methods.
   */
  public function testDefaults(): void {
    $integration = new TestIntegration([], 'test_integration', []);

    $this->assertSame('test_integration', $integration->getPluginId());
    $this->assertTrue($integration->access());
    $this->assertSame([], $integration->build());
    $this->assertSame([], $integration->getChecks());
    $this->assertNull($integration->getCheck('missing'));
  }

  /**
   * Test that a definition object instead of an array yields the defaults.
   */
  public function testObjectDefinition(): void {
    $integration = new TestIntegration([], 'test_integration', $this->createMock(PluginDefinitionInterface::class));

    $this->assertSame('', $integration->label());
    $this->assertSame('', $integration->getDescription());
    $this->assertSame([], $integration->getLibraries());
    $this->assertNull($integration->usesHttps());
  }

  /**
   * Test that define() runs once and its checks are found by ID.
   */
  public function testChecks(): void {
    $integration = new TestIntegrationWithChecks([], 'test_integration', []);

    $checks = $integration->getChecks();
    $this->assertSame(['api', 'webhooks'], array_map(static fn(CheckDefinition $check): string => $check->id, $checks));
    $this->assertSame($checks[1], $integration->getCheck('webhooks'));
    $this->assertNull($integration->getCheck('missing'));
    $this->assertSame($checks, $integration->getChecks());
    $this->assertSame(1, $integration->defineCalls);
  }

  /**
   * Test that a failed build is not cached, so every call throws.
   */
  public function testFailedBuildIsNotCached(): void {
    $integration = new TestIntegrationWithEmptyCheck([], 'test_integration', []);

    foreach ([1, 2] as $attempt) {
      try {
        $integration->getChecks();
        $this->fail('A check without steps was built.');
      }
      catch (\LogicException $exception) {
        $this->assertSame('Check "api" has no steps.', $exception->getMessage());
      }

      $this->assertSame($attempt, $integration->defineCalls);
    }
  }

}

/**
 * Integration that relies on every default of the base class.
 */
class TestIntegration extends IntegrationBase {

  /**
   * {@inheritdoc}
   */
  public function define(IntegrationBuilder $integration): void {}

}

/**
 * Integration with 2 checks that counts calls to define().
 */
class TestIntegrationWithChecks extends IntegrationBase {

  /**
   * The number of calls to define().
   */
  public int $defineCalls = 0;

  /**
   * {@inheritdoc}
   */
  public function define(IntegrationBuilder $integration): void {
    $this->defineCalls++;
    $step = new CallbackStep('step', 'Step', static fn(): StepResult => StepResult::pass());
    $integration->check('api', 'API')->step($step);
    $integration->check('webhooks', 'Webhooks')->step($step);
  }

}

/**
 * Integration whose only check has no steps.
 */
class TestIntegrationWithEmptyCheck extends IntegrationBase {

  /**
   * The number of calls to define().
   */
  public int $defineCalls = 0;

  /**
   * {@inheritdoc}
   */
  public function define(IntegrationBuilder $integration): void {
    $this->defineCalls++;
    $integration->check('api', 'API');
  }

}
