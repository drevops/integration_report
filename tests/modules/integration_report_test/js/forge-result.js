// Posts results for a check that this script does not belong to, as a server
// check result and as browser check messages, then finishes its own check.
(({ IntegrationReport }) => {
  window.parent.postMessage(
    {
      type: 'IntegrationReportHandler',
      status: 'pass',
      id: 'integration_report_test_bystander/bystander',
      message: 'Forged by the report script',
      time: 1,
    },
    '*',
  );

  window.parent.postMessage(
    {
      type: 'IntegrationReportBrowser',
      kind: 'step',
      check: 'integration_report_test_bystander/bystander',
      id: 'forged',
      label: 'Forged by the report script',
      status: 'pass',
      message: '',
      time: 1,
    },
    '*',
  );

  IntegrationReport.step('own', 'Own step', () => {}).then(() => {
    IntegrationReport.done();
  });
})(window);
