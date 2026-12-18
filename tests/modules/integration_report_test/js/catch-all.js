// Makes server calls that only the integration's catch-all handler takes.
(async ({ IntegrationReport }) => {
  const answer = await IntegrationReport.step('any', 'Catch-all answers', () =>
    IntegrationReport.serverCall('anything'),
  );

  let rejected = '';

  try {
    await IntegrationReport.serverCall('unknown');
  } catch (error) {
    rejected = error.message;
  }

  await IntegrationReport.step(
    'answers',
    `Answer: ${answer ? `${answer.check}/${answer.name}` : 'none'} | ${rejected}`,
    () => {},
  );

  IntegrationReport.done();
})(window);
