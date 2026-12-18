/**
 * @file
 * Unit tests for the IntegrationReport API in integration-report-browser.js.
 *
 * Run with `ahoy test-js` or `npm test` from the build/ directory.
 */

describe('IntegrationReport browser API', function () {
  let posted;
  let api;
  const listeners = [];
  const addEventListener = window.addEventListener.bind(window);

  // Each load() runs the module again, so the listeners of earlier loads are
  // removed to keep them from reporting into the current test.
  beforeAll(function () {
    jest
      .spyOn(window, 'addEventListener')
      .mockImplementation(function (type, listener, options) {
        listeners.push([type, listener]);
        addEventListener(type, listener, options);
      });
  });

  afterEach(function () {
    listeners.splice(0).forEach(function ([type, listener]) {
      window.removeEventListener(type, listener);
    });
  });

  function load(settings = {}) {
    document.head.innerHTML = '';
    posted = [];
    window.parent.postMessage = jest.fn(function (message) {
      posted.push(message);
    });
    global.drupalSettings = {
      integrationReport: {
        browser: {
          check: 'stripe/checkout',
          data: { key: 'public' },
          ...settings,
        },
      },
    };

    jest.isolateModules(function () {
      require('./integration-report-browser.js');
    });

    api = window.IntegrationReport;
  }

  function reply(data, source = window.parent) {
    window.dispatchEvent(
      new MessageEvent('message', {
        source,
        data: { type: 'IntegrationReportBrowser', ...data },
      }),
    );
  }

  test('exposes the data from PHP', function () {
    load();
    expect(api.data).toEqual({ key: 'public' });
  });

  test('exposes empty data without settings', function () {
    global.drupalSettings = {};
    window.parent.postMessage = jest.fn();
    jest.isolateModules(function () {
      require('./integration-report-browser.js');
    });

    expect(window.IntegrationReport.data).toEqual({});
  });

  test('reports a passing step and returns its value', async function () {
    load();

    const value = await api.step('sdk', 'SDK loads', () => 'ready');

    expect(value).toBe('ready');
    expect(posted).toEqual([
      expect.objectContaining({
        type: 'IntegrationReportBrowser',
        kind: 'step',
        id: 'sdk',
        label: 'SDK loads',
        status: 'pass',
        message: '',
      }),
    ]);
    expect(posted[0].time).toBeGreaterThanOrEqual(0);
  });

  test('reports a failing step and skips the steps after it', async function () {
    load();
    const later = jest.fn();

    const failed = await api.step('sdk', 'SDK loads', async () => {
      throw new Error('No SDK.');
    });
    const skipped = await api.step('token', 'Token created', later);

    expect(failed).toBeUndefined();
    expect(skipped).toBeUndefined();
    expect(later).not.toHaveBeenCalled();
    expect(
      posted.map((message) => [message.id, message.status, message.message]),
    ).toEqual([
      ['sdk', 'fail', 'No SDK.'],
      ['token', 'skipped', 'Skipped because an earlier step failed.'],
    ]);
  });

  test('reports a thrown value that is not an Error', async function () {
    load();

    await api.step('sdk', 'SDK loads', () => {
      throw 'plain text';
    });

    expect(posted[0].message).toBe('plain text');
  });

  test('sends done once and ignores steps after it', async function () {
    load();

    api.done();
    api.done();
    const value = await api.step('late', 'Late step', () => 'x');

    expect(value).toBeUndefined();
    expect(posted).toEqual([
      { type: 'IntegrationReportBrowser', kind: 'done' },
    ]);
  });

  test('resolves a server call with the answer from the parent', async function () {
    load();

    const promise = api.serverCall('verify', { token: 'tok' });
    expect(posted[0]).toEqual({
      type: 'IntegrationReportBrowser',
      kind: 'serverCall',
      requestId: 1,
      name: 'verify',
      payload: { token: 'tok' },
    });

    reply({
      kind: 'serverCallResult',
      requestId: 1,
      ok: true,
      result: { valid: true },
    });

    await expect(promise).resolves.toEqual({ valid: true });
  });

  test('rejects a server call with the error from the parent', async function () {
    load();

    const promise = api.serverCall('verify');
    reply({
      kind: 'serverCallResult',
      requestId: 1,
      ok: false,
      error: 'Denied.',
    });

    await expect(promise).rejects.toThrow('Denied.');
    expect(posted[0].payload).toEqual({});
  });

  test('ignores replies that are not for a pending call from the parent', async function () {
    jest.useFakeTimers();
    load();

    const promise = api.serverCall('verify');
    reply({
      kind: 'serverCallResult',
      requestId: 99,
      ok: true,
      result: 'wrong id',
    });
    reply({ kind: 'other', requestId: 1, ok: true, result: 'wrong kind' });
    window.dispatchEvent(
      new MessageEvent('message', { source: window.parent, data: null }),
    );
    window.dispatchEvent(
      new MessageEvent('message', {
        source: null,
        data: {
          type: 'IntegrationReportBrowser',
          kind: 'serverCallResult',
          requestId: 1,
          ok: true,
          result: 'wrong source',
        },
      }),
    );

    jest.advanceTimersByTime(30000);

    await expect(promise).rejects.toThrow('The server call timed out.');
    jest.useRealTimers();
  });

  test("rejects a server call whose payload can't be posted", async function () {
    load();
    window.parent.postMessage = jest.fn(function () {
      throw new Error('DataCloneError');
    });

    await expect(api.serverCall('verify', { fn() {} })).rejects.toThrow(
      'DataCloneError',
    );
  });

  test('loads the check script after the API is ready', function () {
    load({ script: '/modules/custom/my_module/js/check.js' });

    const script = document.head.querySelector('script');
    expect(script).not.toBeNull();
    expect(script.getAttribute('src')).toBe(
      '/modules/custom/my_module/js/check.js',
    );
  });

  test("fails the check when the script can't be loaded", function () {
    load({ script: '/missing.js' });

    document.head.querySelector('script').dispatchEvent(new Event('error'));

    expect(posted).toEqual([
      expect.objectContaining({
        kind: 'step',
        id: 'script',
        status: 'fail',
        message: 'The script could not be loaded.',
      }),
      { type: 'IntegrationReportBrowser', kind: 'done' },
    ]);
  });

  test.each([
    ['an error', new Event('error')],
    ['a rejected promise', new Event('unhandledrejection')],
  ])('fails the check on %s outside a step', function (name, event) {
    load();

    window.dispatchEvent(event);
    window.dispatchEvent(event);

    expect(posted).toEqual([
      expect.objectContaining({
        kind: 'step',
        id: 'script',
        status: 'fail',
        message: 'The script threw an error.',
      }),
      { type: 'IntegrationReportBrowser', kind: 'done' },
    ]);
  });
});
