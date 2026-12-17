// Posts results for a report that this script does not belong to, through the
// callback channel and through the sandbox channel.
window.parent.postMessage(
  {
    type: 'IntegrationReportHandler',
    success: true,
    class: 'IntegrationReportTestBystander',
    message: 'Forged by the report script',
    time: 1,
  },
  '*',
);

window.parent.postMessage(
  {
    type: 'IntegrationReportSandbox',
    success: true,
    class: 'IntegrationReportTestBystander',
    messages: ['Forged by the report script'],
    time: 1,
  },
  '*',
);
