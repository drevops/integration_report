<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Kernel;

use Drupal\integration_report\IntegrationReportPluginManager;
use Drupal\integration_report\IntegrationReportPluginManagerInterface;
use Drupal\integration_report_example\Plugin\IntegrationReport\IntegrationReportExample2;
use Drupal\integration_report_test\Plugin\IntegrationReport\IntegrationReportTestPayload;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests discovery and instantiation of integration report plugins.
 *
 * @coversDefaultClass \Drupal\integration_report\IntegrationReportPluginManager
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationReportPluginManagerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['integration_report', 'integration_report_example', 'integration_report_test'];

  /**
   * Test that the service and its autowire alias resolve to the manager.
   */
  public function testService(): void {
    $manager = $this->container->get('plugin.manager.integration_report');

    $this->assertSame(IntegrationReportPluginManager::class, $manager::class);
    $this->assertSame($manager, $this->container->get(IntegrationReportPluginManagerInterface::class));
  }

  /**
   * Test that attributes become definitions.
   */
  public function testDefinitions(): void {
    $definitions = $this->manager()->getDefinitions();

    $this->assertEqualsCanonicalizing(['integration_report_example_1', 'integration_report_example_2', 'integration_report_test_payload', 'integration_report_test_bystander'], array_keys($definitions));

    $example = $definitions['integration_report_example_2'];
    $this->assertSame(IntegrationReportExample2::class, $example['class']);
    $this->assertSame('integration_report_example', $example['provider']);
    $this->assertSame('Report example 2', (string) $example['label']);
    $this->assertSame(1, $example['weight']);
    $this->assertSame(['integration_report_example/example'], $example['libraries']);
    $this->assertTrue($example['useCallback']);
    $this->assertNull($example['secureCallback']);

    $this->assertFalse($definitions['integration_report_test_bystander']['useCallback']);
  }

  /**
   * Test that getReports() sorts by weight and then by label.
   *
   * @param array<string, array<string, mixed>|null> $overrides
   *   Definition overrides keyed by plugin ID, applied by the alter hook.
   * @param array<int, string> $expected
   *   The expected plugin IDs, in order.
   *
   * @dataProvider dataProviderGetReportsOrder
   */
  #[DataProvider('dataProviderGetReportsOrder')]
  public function testGetReportsOrder(array $overrides, array $expected): void {
    $this->container->get('state')->set('integration_report_test.info_alter', $overrides);

    $this->assertSame($expected, array_keys($this->manager()->getReports()));
  }

  /**
   * Data provider for testGetReportsOrder().
   *
   * @return array<string, array<int, mixed>>
   *   The definition overrides and the expected order.
   */
  public static function dataProviderGetReportsOrder(): array {
    return [
      'weights from attributes, ties by label' => [
        [],
        ['integration_report_test_bystander', 'integration_report_test_payload', 'integration_report_example_1', 'integration_report_example_2'],
      ],
      'negative weight first' => [
        ['integration_report_example_2' => ['weight' => -10]],
        ['integration_report_example_2', 'integration_report_test_bystander', 'integration_report_test_payload', 'integration_report_example_1'],
      ],
      'heavier weight last' => [
        ['integration_report_test_bystander' => ['weight' => 5]],
        ['integration_report_test_payload', 'integration_report_example_1', 'integration_report_example_2', 'integration_report_test_bystander'],
      ],
      'removed by the alter hook' => [
        ['integration_report_test_payload' => NULL, 'integration_report_example_1' => NULL],
        ['integration_report_test_bystander', 'integration_report_example_2'],
      ],
    ];
  }

  /**
   * Test that the alter hook changes the definition the report reads.
   */
  public function testAlterHook(): void {
    $this->container->get('state')->set('integration_report_test.info_alter', [
      'integration_report_example_1' => ['useCallback' => FALSE, 'secureCallback' => TRUE, 'libraries' => ['integration_report_test/marker']],
    ]);

    $report = $this->manager()->getReport('integration_report_example_1');

    $this->assertNotNull($report);
    $this->assertFalse($report->usesCallback());
    $this->assertTrue($report->isSecureCallback());
    $this->assertSame(['integration_report_test/marker'], $report->getLibraries());
  }

  /**
   * Test that getReport() autowires the constructor and finds known IDs only.
   */
  public function testGetReport(): void {
    $this->container->get('state')->set('integration_report_test.payload', ['access' => FALSE, 'library' => 'marker']);

    $report = $this->manager()->getReport('integration_report_test_payload');

    $this->assertInstanceOf(IntegrationReportTestPayload::class, $report);
    $this->assertSame('integration_report_test_payload', $report->getPluginId());
    $this->assertSame('Payload test report', (string) $report->label());
    $this->assertFalse($report->access(), 'The autowired state service reached the report.');
    $this->assertSame(['integration_report_test/marker'], $report->getLibraries());

    $this->assertNull($this->manager()->getReport('missing'));
    $this->assertNull($this->manager()->getReport(''));
  }

  /**
   * Returns the plugin manager with its definitions cache cleared.
   */
  protected function manager(): IntegrationReportPluginManagerInterface {
    $manager = $this->container->get('plugin.manager.integration_report');
    $manager->clearCachedDefinitions();

    return $manager;
  }

}
