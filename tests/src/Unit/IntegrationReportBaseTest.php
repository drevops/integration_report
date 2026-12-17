<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\IntegrationReportBase;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for IntegrationReportBase.
 *
 * @covers \Drupal\integration_report\IntegrationReportBase
 *
 * @group integration_report
 */
#[Group('integration_report')]
class IntegrationReportBaseTest extends UnitTestCase {

  /**
   * Test that the accessors read the plugin definition.
   *
   * @param array<string, mixed> $definition
   *   The plugin definition.
   * @param string $method
   *   The accessor.
   * @param mixed $expected
   *   The expected value.
   *
   * @dataProvider dataProviderDefinitionAccessors
   */
  #[DataProvider('dataProviderDefinitionAccessors')]
  public function testDefinitionAccessors(array $definition, string $method, mixed $expected): void {
    $report = new TestIntegrationReport([], 'test_report', $definition);

    $this->assertSame($expected, $report->{$method}());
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
      'description' => [['description' => $description], 'getDescription', $description],
      'description NULL' => [['description' => NULL], 'getDescription', ''],
      'description missing' => [[], 'getDescription', ''],
      'libraries' => [['libraries' => ['my_module/report']], 'getLibraries', ['my_module/report']],
      'libraries missing' => [[], 'getLibraries', []],
      'useCallback TRUE' => [['useCallback' => TRUE], 'usesCallback', TRUE],
      'useCallback FALSE' => [['useCallback' => FALSE], 'usesCallback', FALSE],
      'useCallback missing' => [[], 'usesCallback', TRUE],
      'secureCallback TRUE' => [['secureCallback' => TRUE], 'isSecureCallback', TRUE],
      'secureCallback FALSE' => [['secureCallback' => FALSE], 'isSecureCallback', FALSE],
      'secureCallback NULL' => [['secureCallback' => NULL], 'isSecureCallback', NULL],
      'secureCallback missing' => [[], 'isSecureCallback', NULL],
    ];
  }

  /**
   * Test the defaults of the overridable methods.
   */
  public function testDefaults(): void {
    $report = new TestIntegrationReport([], 'test_report', []);
    $report->setStringTranslation($this->getStringTranslationStub());

    $this->assertSame('test_report', $report->getPluginId());
    $this->assertTrue($report->access());
    $this->assertSame([], $report->build());

    $result = $report->callback();
    $this->assertFalse($result['success']);
    $this->assertCount(1, $result['messages']);
    $this->assertStringContainsString('test_report', (string) $result['messages'][0]);
    $this->assertStringContainsString('useCallback: FALSE', (string) $result['messages'][0]);
  }

}

/**
 * Report that relies on every default of the base class.
 */
class TestIntegrationReport extends IntegrationReportBase {

}
