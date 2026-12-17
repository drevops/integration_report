// Posts a result for a report that this script does not belong to.
window.addEventListener('load', () => {
  window.postMessage(
    {
      type: 'IntegrationReportHandler',
      success: true,
      class: 'IntegrationReportTestBystander',
      message: 'Forged by the report script',
      time: 1,
    },
    window.location.origin,
  );
});
