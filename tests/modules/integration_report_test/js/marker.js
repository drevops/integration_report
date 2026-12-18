// Marks the window it runs in and reports the data from PHP.
window.integrationReportTestJsRan = true;

(async ({ IntegrationReport }) => {
  await IntegrationReport.step('marker', 'Marker script ran', () => {
    if (IntegrationReport.data.marker !== 'from-php') {
      throw new Error('The data from PHP is missing.');
    }
  });

  IntegrationReport.done();
})(window);
