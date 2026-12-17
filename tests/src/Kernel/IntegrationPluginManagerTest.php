<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Kernel;

use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\IntegrationPluginManager;
use Drupal\integration_report\IntegrationPluginManagerInterface;
use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Runner\CheckRunner;
use Drupal\integration_report\Runner\CheckRunnerInterface;
use Drupal\integration_report_example\Plugin\Integration\ExampleLibraryIntegration;
use Drupal\integration_report_test\Plugin\Integration\PayloadTestIntegration;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests discovery of integration plugins and running their checks.
 *
 * @coversDefaultClass \Drupal\integration_report\IntegrationPluginManager
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationPluginManagerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['integration_report', 'integration_report_example', 'integration_report_test'];

  /**
   * Test that the services and their autowire aliases resolve.
   */
  public function testServices(): void {
    $manager = $this->container->get('plugin.manager.integration_report.integration');
    $this->assertSame(IntegrationPluginManager::class, $manager::class);
    $this->assertSame($manager, $this->container->get(IntegrationPluginManagerInterface::class));

    $runner = $this->container->get('integration_report.check_runner');
    $this->assertSame(CheckRunner::class, $runner::class);
    $this->assertSame($runner, $this->container->get(CheckRunnerInterface::class));
  }

  /**
   * Test that attributes become definitions.
   */
  public function testDefinitions(): void {
    $definitions = $this->manager()->getDefinitions();

    $this->assertEqualsCanonicalizing(['integration_report_example_site', 'integration_report_example_library', 'integration_report_test_payload', 'integration_report_test_bystander'], array_keys($definitions));

    $example = $definitions['integration_report_example_library'];
    $this->assertSame(ExampleLibraryIntegration::class, $example['class']);
    $this->assertSame('integration_report_example', $example['provider']);
    $this->assertSame('Example with a library', (string) $example['label']);
    $this->assertSame(1, $example['weight']);
    $this->assertSame(['integration_report_example/example'], $example['libraries']);
    $this->assertNull($example['https']);
  }

  /**
   * Test that getIntegrations() sorts by weight and then by label.
   *
   * @param array<string, array<string, mixed>|null> $overrides
   *   Definition overrides keyed by plugin ID, applied by the alter hook.
   * @param array<int, string> $expected
   *   The expected plugin IDs, in order.
   */
  #[DataProvider('dataProviderGetIntegrationsOrder')]
  public function testGetIntegrationsOrder(array $overrides, array $expected): void {
    $this->container->get('state')->set('integration_report_test.info_alter', $overrides);

    $this->assertSame($expected, array_keys($this->manager()->getIntegrations()));
  }

  /**
   * Data provider for testGetIntegrationsOrder().
   *
   * @return array<string, array<int, mixed>>
   *   The definition overrides and the expected order.
   */
  public static function dataProviderGetIntegrationsOrder(): array {
    return [
      'weights from attributes, ties by label' => [
        [],
        ['integration_report_test_bystander', 'integration_report_example_site', 'integration_report_test_payload', 'integration_report_example_library'],
      ],
      'negative weight first' => [
        ['integration_report_example_library' => ['weight' => -10]],
        ['integration_report_example_library', 'integration_report_test_bystander', 'integration_report_example_site', 'integration_report_test_payload'],
      ],
      'heavier weight last' => [
        ['integration_report_test_bystander' => ['weight' => 5]],
        ['integration_report_example_site', 'integration_report_test_payload', 'integration_report_example_library', 'integration_report_test_bystander'],
      ],
      'removed by the alter hook' => [
        ['integration_report_test_payload' => NULL, 'integration_report_example_site' => NULL],
        ['integration_report_test_bystander', 'integration_report_example_library'],
      ],
    ];
  }

  /**
   * Test that the alter hook changes the definition the integration reads.
   */
  public function testAlterHook(): void {
    $this->container->get('state')->set('integration_report_test.info_alter', [
      'integration_report_example_site' => ['https' => TRUE, 'libraries' => ['integration_report_test/marker']],
    ]);

    $integration = $this->manager()->getIntegration('integration_report_example_site');

    $this->assertNotNull($integration);
    $this->assertTrue($integration->usesHttps());
    $this->assertSame(['integration_report_test/marker'], $integration->getLibraries());
  }

  /**
   * Test that getIntegration() autowires the constructor and finds known IDs.
   */
  public function testGetIntegration(): void {
    $this->container->get('state')->set('integration_report_test.payload', ['access' => FALSE, 'library' => 'marker']);

    $integration = $this->manager()->getIntegration('integration_report_test_payload');

    $this->assertInstanceOf(PayloadTestIntegration::class, $integration);
    $this->assertSame('integration_report_test_payload', $integration->getPluginId());
    $this->assertSame('Payload test integration', (string) $integration->label());
    $this->assertFalse($integration->access(), 'The autowired state service reached the integration.');
    $this->assertSame(['integration_report_test/marker'], $integration->getLibraries());

    $this->assertNull($this->manager()->getIntegration('missing'));
    $this->assertNull($this->manager()->getIntegration(''));
  }

  /**
   * Test that a check defined by a plugin runs end to end through the runner.
   */
  public function testRunDefinedCheck(): void {
    $this->container->get('state')->set('integration_report_test.payload', [
      'messages' => ['First message', 'Second message'],
      'success' => FALSE,
    ]);

    $integration = $this->manager()->getIntegration('integration_report_test_payload');
    $this->assertNotNull($integration);

    $check = $integration->getCheck('payload');
    $this->assertNotNull($check);
    $this->assertSame('Payload check', $check->label);
    $this->assertCount(3, $check->steps);

    $result = $this->container->get(CheckRunnerInterface::class)->run($check);

    $this->assertSame(ResultStatus::Fail, $result->status());
    $this->assertSame(['message_0', 'message_1', 'result'], array_map(static fn(StepResult $step_result): string => $step_result->stepId, $result->stepResults));
    $this->assertSame('First message', $result->stepResults[0]->message);
    $this->assertSame(ResultStatus::Pass, $result->stepResults[1]->status);
    $this->assertSame(ResultStatus::Fail, $result->stepResults[2]->status);
    $this->assertSame('The payload failed the check.', $result->stepResults[2]->message);
  }

  /**
   * Returns the plugin manager with its definitions cache cleared.
   */
  protected function manager(): IntegrationPluginManagerInterface {
    $manager = $this->container->get('plugin.manager.integration_report.integration');
    $manager->clearCachedDefinitions();

    return $manager;
  }

}
