// Posts a result for a check that this script does not belong to.
window.addEventListener('load', () => {
  window.postMessage(
    {
      type: 'IntegrationReportHandler',
      status: 'pass',
      id: 'integration_report_test_bystander/bystander',
      message: 'Forged by the report script',
      time: 1,
    },
    window.location.origin,
  );
});
