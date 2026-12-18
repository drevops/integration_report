/**
 * @file
 * The script of the example browser check.
 *
 * Runs in an isolated frame and reports its steps through IntegrationReport.
 */

(async ({ IntegrationReport }) => {
  const { data } = IntegrationReport;

  const answer = await IntegrationReport.step(
    'server_call',
    'Site answers a server call',
    () => IntegrationReport.serverCall('echo', { greeting: data.greeting }),
  );

  await IntegrationReport.step('answer', 'Answer matches the data', () => {
    if (!answer || answer.greeting !== data.greeting) {
      throw new Error('The answer does not match the data.');
    }
  });

  IntegrationReport.done();
})(window);
