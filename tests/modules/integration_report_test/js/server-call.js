// Makes a listed server call, a failing one and an unlisted one, and reports
// what each returned.
(async ({ IntegrationReport }) => {
  const answer = await IntegrationReport.step('echo', 'Echo answers', () =>
    IntegrationReport.serverCall('echo', { value: 'ping', count: 2 }),
  );

  await IntegrationReport.step('echo_value', 'Echo returns the payload', () => {
    if (!answer || answer.echo.value !== 'ping' || answer.echo.count !== 2) {
      throw new Error('The echo answer is wrong.');
    }
  });

  let thrown = '';

  try {
    await IntegrationReport.serverCall('throw');
  } catch (error) {
    thrown = error.message;
  }

  let unlisted = '';

  try {
    await IntegrationReport.serverCall('unlisted');
  } catch (error) {
    unlisted = error.message;
  }

  await IntegrationReport.step(
    'errors',
    `Errors: ${thrown} | ${unlisted}`,
    () => {},
  );

  IntegrationReport.done();
})(window);
