// Fails a step, so the steps after it report as skipped.
(async ({ IntegrationReport }) => {
  await IntegrationReport.step('first', 'First step', () => {});
  await IntegrationReport.step('broken', 'Broken step', () => {
    throw new Error('Vendor SDK did not load.');
  });
  await IntegrationReport.step('later', 'Later step', () => {
    window.integrationReportTestLaterRan = true;
  });

  IntegrationReport.done();
})(window);
