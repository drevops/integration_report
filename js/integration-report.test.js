/**
 * @file
 * Unit tests for Drupal.IntegrationReport in integration-report.js.
 *
 * Run with `ahoy test-js` or `npm test` from the build/ directory.
 */

describe('Drupal.IntegrationReport', function () {
  beforeAll(function () {
    global.Drupal = {
      checkPlain(value) {
        return String(value).replace(/[&<>"']/g, function (c) {
          return `&#${c.charCodeAt(0)};`;
        });
      },
      url(path) {
        return `/${path}`;
      },
      behaviors: {},
    };
    global.once = jest.fn(function () {
      return [];
    });

    require('./integration-report.js');
  });

  beforeEach(function () {
    document.body.innerHTML = '';
  });

  describe('sanitizeHtml()', function () {
    test('preserves safe inline and list tags', function () {
      const out = Drupal.IntegrationReport.sanitizeHtml(
        '<ul><li><strong>safe</strong> <em>text</em></li></ul>',
      );
      expect(out).toContain('<ul>');
      expect(out).toContain('<li>');
      expect(out).toContain('<strong>');
      expect(out).toContain('<em>');
      expect(out).toContain('safe');
      expect(out).toContain('text');
    });

    test('strips script tags entirely including their contents', function () {
      const out = Drupal.IntegrationReport.sanitizeHtml(
        '<p>ok</p><script>window.x = true;</script>',
      );
      expect(out).not.toContain('<script');
      expect(out).not.toContain('window.x = true');
    });

    test('strips iframe, style, object, and form elements', function () {
      ['iframe', 'style', 'object', 'embed', 'form', 'input'].forEach(
        function (tag) {
          const out = Drupal.IntegrationReport.sanitizeHtml(
            `<${tag}>content</${tag}>`,
          );
          expect(out).not.toContain(`<${tag}`);
        },
      );
    });

    test('strips img tag with onerror handler', function () {
      const out = Drupal.IntegrationReport.sanitizeHtml(
        '<img src="x" onerror="window.xss=true">',
      );
      expect(out).not.toContain('<img');
      expect(out).not.toContain('onerror');
    });

    test('strips event handler attributes from allowed tags', function () {
      const out = Drupal.IntegrationReport.sanitizeHtml(
        '<ul onmouseover="x()"><li onclick="y()">item</li></ul>',
      );
      expect(out).not.toContain('onmouseover');
      expect(out).not.toContain('onclick');
      expect(out).toContain('<ul>');
      expect(out).toContain('<li>');
      expect(out).toContain('item');
    });

    test('strips javascript: href', function () {
      const out = Drupal.IntegrationReport.sanitizeHtml(
        '<a href="javascript:alert(1)">link</a>',
      );
      expect(out).not.toMatch(/href="javascript:/i);
    });

    test('strips javascript: href with whitespace and casing variations', function () {
      const out = Drupal.IntegrationReport.sanitizeHtml(
        '<a href="  JavaScript:alert(1)">link</a>',
      );
      expect(out).not.toMatch(/javascript:/i);
    });

    test('strips javascript: href obfuscated with control characters', function () {
      ['java&#9;script:', 'java&#10;script:', '&#1;javascript:'].forEach(
        function (scheme) {
          const out = Drupal.IntegrationReport.sanitizeHtml(
            `<a href="${scheme}alert(1)">link</a>`,
          );
          expect(out).not.toContain('href');
        },
      );
    });

    test('strips an href that does not parse as a URL', function () {
      const out = Drupal.IntegrationReport.sanitizeHtml(
        '<a href="http://[">link</a>',
      );
      expect(out).not.toContain('href');
    });

    test('strips data: href', function () {
      const out = Drupal.IntegrationReport.sanitizeHtml(
        '<a href="data:text/html,<script>evil</script>">link</a>',
      );
      expect(out).not.toMatch(/href="data:/i);
    });

    test('strips vbscript: href', function () {
      const out = Drupal.IntegrationReport.sanitizeHtml(
        '<a href="vbscript:msgbox(1)">link</a>',
      );
      expect(out).not.toMatch(/href="vbscript:/i);
    });

    test('preserves a safe relative href', function () {
      const out = Drupal.IntegrationReport.sanitizeHtml(
        '<a href="/safe/path" title="t">link</a>',
      );
      expect(out).toContain('/safe/path');
      expect(out).toContain('title="t"');
    });

    test('preserves text content of disallowed but non-dangerous tags', function () {
      const out = Drupal.IntegrationReport.sanitizeHtml(
        '<section>hello <article>world</article></section>',
      );
      expect(out).not.toContain('<section');
      expect(out).not.toContain('<article');
      expect(out).toContain('hello');
      expect(out).toContain('world');
    });

    test('coerces non-string input', function () {
      expect(Drupal.IntegrationReport.sanitizeHtml(123)).toBe('123');
      expect(Drupal.IntegrationReport.sanitizeHtml(null)).toBe('null');
    });
  });

  // Builds a check as the integration-report-check template renders it.
  function checkMarkup(key, frame = '<iframe src="/check"></iframe>') {
    const id = `region-${key.replace(/\W/g, '-')}`;

    return `
      <div class="integration-report-check warning" data-status-result="${key}">
        <div class="integration-report-check__header">
          <h3><button type="button" class="integration-report-toggle" aria-expanded="false" aria-controls="${id}">
            <span class="ajax-progress"></span>
            <span class="integration-report-status status-report-response">Loading...</span>
          </button></h3>
          <button type="button" data-rerun-check="${key}" disabled>Run again</button>
        </div>
        <div id="${id}" class="integration-report-check__region" hidden>
          <div class="integration-report-steps status-report-message"></div>
          <div data-debug-result="${key}">${frame}</div>
        </div>
      </div>`;
  }

  // Builds an integration as the integration-report-integration template
  // renders it.
  function groupMarkup(integrationId, checks) {
    return `
      <section class="integration-report-integration" data-integration="${integrationId}">
        <div class="integration-report-integration__header">
          <h2><button type="button" class="integration-report-toggle" aria-expanded="false" aria-controls="group-${integrationId}">
            <span class="integration-report-status">Loading...</span>
          </button></h2>
          <button type="button" data-rerun-integration="${integrationId}" disabled>Run again</button>
        </div>
        <div id="group-${integrationId}" class="integration-report-integration__region" hidden>
          ${checks.join('')}
        </div>
      </section>`;
  }

  function findCheck(key) {
    return Array.from(document.querySelectorAll('[data-status-result]')).find(
      (el) => el.dataset.statusResult === key,
    );
  }

  function findGroup(integrationId) {
    return Array.from(document.querySelectorAll('[data-integration]')).find(
      (el) => el.dataset.integration === integrationId,
    );
  }

  function groupStatus(integrationId) {
    return findGroup(integrationId).querySelector(
      '.integration-report-integration__header .integration-report-status',
    ).textContent;
  }

  function checkToggle(key) {
    return findCheck(key).querySelector(
      '.integration-report-check__header .integration-report-toggle',
    );
  }

  function groupToggle(integrationId) {
    return findGroup(integrationId).querySelector(
      '.integration-report-integration__header .integration-report-toggle',
    );
  }

  describe('statusReceived()', function () {
    const KEY = 'stripe/api';

    beforeEach(function () {
      document.body.innerHTML = groupMarkup('stripe', [checkMarkup(KEY)]);
    });

    test.each([
      ['pass', 'ok', 'OK (120ms)'],
      ['slow', 'warning', 'SLOW (120ms)'],
      ['fail', 'error', 'FAIL (120ms)'],
      ['maybe', 'error', 'FAIL (120ms)'],
      [undefined, 'error', 'FAIL (120ms)'],
    ])('shows status %s as %s', function (status, className, text) {
      Drupal.IntegrationReport.statusReceived(status, KEY, '', 120);

      const row = findCheck(KEY);
      expect(row.classList.contains('status-report-complete')).toBe(true);
      expect(Array.from(row.classList)).toEqual(
        expect.arrayContaining([className]),
      );
      ['ok', 'warning', 'error']
        .filter((name) => name !== className)
        .forEach((name) => expect(row.classList.contains(name)).toBe(false));
      expect(row.querySelector('.status-report-response').textContent).toBe(
        text,
      );
    });

    test('expands the check and its integration on failure', function () {
      Drupal.IntegrationReport.statusReceived('fail', KEY, 'oops', 75);

      expect(checkToggle(KEY).getAttribute('aria-expanded')).toBe('true');
      expect(findCheck(KEY).querySelector('[id^="region-"]').hidden).toBe(
        false,
      );
      expect(groupToggle('stripe').getAttribute('aria-expanded')).toBe('true');
      expect(document.getElementById('group-stripe').hidden).toBe(false);
      expect(
        document
          .querySelector('[data-debug-result]')
          .classList.contains('open'),
      ).toBe(true);
    });

    test('keeps a passing check collapsed and its frame closed', function () {
      document.querySelector('[data-debug-result]').classList.add('open');

      Drupal.IntegrationReport.statusReceived('pass', KEY, '', 50);

      expect(checkToggle(KEY).getAttribute('aria-expanded')).toBe('false');
      expect(groupToggle('stripe').getAttribute('aria-expanded')).toBe('false');
      expect(
        document
          .querySelector('[data-debug-result]')
          .classList.contains('open'),
      ).toBe(false);
    });

    test('enables the run button of the check', function () {
      Drupal.IntegrationReport.statusReceived('pass', KEY, '', 50);

      expect(findCheck(KEY).querySelector('[data-rerun-check]').disabled).toBe(
        false,
      );
    });

    test('returns silently when target row is missing', function () {
      expect(function () {
        Drupal.IntegrationReport.statusReceived('pass', 'NotInDom', '', 100);
      }).not.toThrow();
    });

    test('replaces the steps with the sanitized message', function () {
      Drupal.IntegrationReport.statusReceived('pass', KEY, '<p>first</p>', 1);
      Drupal.IntegrationReport.statusReceived(
        'pass',
        KEY,
        '<ul><li>safe</li></ul><script>window.xss=true</script>',
        100,
      );

      const messageHtml = document.querySelector(
        '.status-report-message',
      ).innerHTML;
      expect(messageHtml).toContain('<ul>');
      expect(messageHtml).toContain('safe');
      expect(messageHtml).not.toContain('first');
      expect(messageHtml).not.toContain('<script');
      expect(messageHtml).not.toContain('window.xss=true');
    });

    test('works for a check outside an integration', function () {
      document.body.innerHTML = checkMarkup(KEY);

      Drupal.IntegrationReport.statusReceived('fail', KEY, '', 1);

      expect(findCheck(KEY).classList.contains('error')).toBe(true);
    });
  });

  describe('updateIntegration()', function () {
    beforeEach(function () {
      document.body.innerHTML = groupMarkup('stripe', [
        checkMarkup('stripe/a'),
        checkMarkup('stripe/b'),
      ]);
    });

    test.each([
      ['no result yet', [], 'Loading...', null, true],
      ['1 pass of 2', ['pass'], 'Loading...', null, true],
      ['1 slow of 2', ['slow'], 'Loading...', null, true],
      ['1 fail of 2', ['fail'], 'FAIL', 'error', true],
      ['2 passes', ['pass', 'pass'], 'OK', 'ok', false],
      ['a pass and a slow', ['pass', 'slow'], 'SLOW', 'warning', false],
      ['a slow and a fail', ['slow', 'fail'], 'FAIL', 'error', false],
    ])(
      'shows %s as the worst status',
      function (name, statuses, text, className, disabled) {
        statuses.forEach((status, i) => {
          Drupal.IntegrationReport.statusReceived(
            status,
            ['stripe/a', 'stripe/b'][i],
            '',
            1,
          );
        });

        const group = findGroup('stripe');
        expect(groupStatus('stripe')).toBe(text);
        ['ok', 'warning', 'error'].forEach((name) =>
          expect(group.classList.contains(name)).toBe(name === className),
        );
        expect(group.querySelector('[data-rerun-integration]').disabled).toBe(
          disabled,
        );
      },
    );

    test.each([
      [
        'a pass and a not-run',
        ['pass', 'skipped'],
        'skipped',
        'Not run yet',
        null,
      ],
      ['2 not-runs', ['skipped', 'skipped'], 'skipped', 'Not run yet', null],
      ['a not-run and a slow', ['skipped', 'slow'], 'slow', 'SLOW', 'warning'],
      ['a not-run and a fail', ['skipped', 'fail'], 'fail', 'FAIL', 'error'],
    ])(
      'ranks a check that has not run: %s',
      function (name, statuses, worst, text, className) {
        const group = findGroup('stripe');

        statuses.forEach((status, i) => {
          const row = findCheck(['stripe/a', 'stripe/b'][i]);
          row.classList.add('status-report-complete');
          row.dataset.status = status;
        });

        Drupal.IntegrationReport.updateIntegration(group);

        expect(groupStatus('stripe')).toBe(text);
        expect(group.dataset.status).toBe(worst);
        ['ok', 'warning', 'error'].forEach((name) =>
          expect(group.classList.contains(name)).toBe(name === className),
        );
        expect(group.querySelector('[data-rerun-integration]').disabled).toBe(
          false,
        );
      },
    );

    test('shows a posted skipped status as a failure', function () {
      Drupal.IntegrationReport.statusReceived('skipped', 'stripe/a', '', 1);

      expect(findCheck('stripe/a').dataset.status).toBe('fail');
    });

    test('leaves an integration without checks alone', function () {
      document.body.innerHTML = groupMarkup('empty', []);
      const group = findGroup('empty');

      Drupal.IntegrationReport.updateIntegration(group);
      Drupal.IntegrationReport.updateIntegration(null);

      expect(groupStatus('empty')).toBe('Loading...');
      expect(group.dataset.status).toBeUndefined();
    });
  });

  describe('toggle()', function () {
    test('flips the region and its aria-expanded state', function () {
      document.body.innerHTML = groupMarkup('stripe', [
        checkMarkup('stripe/a'),
      ]);
      const button = groupToggle('stripe');

      Drupal.IntegrationReport.toggle(button);
      expect(button.getAttribute('aria-expanded')).toBe('true');
      expect(document.getElementById('group-stripe').hidden).toBe(false);

      Drupal.IntegrationReport.toggle(button);
      expect(button.getAttribute('aria-expanded')).toBe('false');
      expect(document.getElementById('group-stripe').hidden).toBe(true);
    });

    test('ignores a missing button and a missing region', function () {
      document.body.innerHTML =
        '<button aria-expanded="false" aria-controls="missing"></button>';
      const button = document.querySelector('button');

      expect(() =>
        Drupal.IntegrationReport.setExpanded(null, true),
      ).not.toThrow();
      Drupal.IntegrationReport.toggle(button);

      expect(button.getAttribute('aria-expanded')).toBe('true');
    });
  });

  describe('rerun', function () {
    beforeEach(function () {
      Drupal.IntegrationReport.browserStates = new Map();
      window.drupalSettings = {
        integrationReport: {
          browserChecks: { 'stripe/browser': { slowAfter: 1000 } },
        },
      };
      document.body.innerHTML = groupMarkup('stripe', [
        checkMarkup('stripe/api', '<iframe src="/check/api"></iframe>'),
        checkMarkup(
          'stripe/browser',
          '<iframe src="/check/browser" data-browser-check="stripe/browser"></iframe>',
        ),
      ]);
    });

    function frameOf(key) {
      return findCheck(key).querySelector('iframe');
    }

    test('resets a finished check and loads its frame again', function () {
      Drupal.IntegrationReport.statusReceived('fail', 'stripe/api', 'Bad', 9);
      const frame = frameOf('stripe/api');
      const setAttribute = jest.spyOn(frame, 'setAttribute');

      Drupal.IntegrationReport.rerunCheck('stripe/api');

      const row = findCheck('stripe/api');
      expect(setAttribute).toHaveBeenCalledWith('src', '/check/api');
      expect(row.classList.contains('status-report-complete')).toBe(false);
      expect(row.classList.contains('warning')).toBe(true);
      expect(row.classList.contains('error')).toBe(false);
      expect(row.dataset.status).toBeUndefined();
      expect(row.querySelector('.status-report-response').textContent).toBe(
        'Loading...',
      );
      expect(row.querySelector('.status-report-message').innerHTML).toBe('');
      expect(row.querySelector('[data-rerun-check]').disabled).toBe(true);
      expect(
        row.querySelector('[data-debug-result]').classList.contains('open'),
      ).toBe(false);
      expect(groupStatus('stripe')).toBe('Loading...');
    });

    test('loads the frame of a check that did not run on page load', function () {
      document.body.innerHTML = groupMarkup('stripe', [
        checkMarkup(
          'stripe/cert',
          '<iframe data-src="/check/cert"></iframe>',
        ).replace(
          'class="integration-report-check warning"',
          'class="integration-report-check status-report-complete" data-status="skipped"',
        ),
      ]);
      const frame = frameOf('stripe/cert');

      Drupal.IntegrationReport.rerunCheck('stripe/cert');

      expect(frame.getAttribute('src')).toBe('/check/cert');
      expect(findCheck('stripe/cert').dataset.status).toBeUndefined();
      expect(groupStatus('stripe')).toBe('Loading...');

      const setAttribute = jest.spyOn(frame, 'setAttribute');
      Drupal.IntegrationReport.statusReceived('pass', 'stripe/cert', '', 1);
      Drupal.IntegrationReport.rerunCheck('stripe/cert');
      expect(setAttribute).toHaveBeenCalledWith('src', '/check/cert');
    });

    test('leaves a check that is still running alone', function () {
      const setAttribute = jest.spyOn(frameOf('stripe/api'), 'setAttribute');

      Drupal.IntegrationReport.rerunCheck('stripe/api');
      Drupal.IntegrationReport.rerunCheck('missing/check');

      expect(setAttribute).not.toHaveBeenCalled();
    });

    test('restarts the state and the timer of a browser check', function () {
      jest.useFakeTimers();
      Drupal.IntegrationReport.startBrowserTimer('stripe/browser');
      Drupal.IntegrationReport.browserDone('stripe/browser', {
        slowAfter: 1000,
      });
      const old = Drupal.IntegrationReport.browserStates.get('stripe/browser');
      expect(old.finished).toBe(true);

      Drupal.IntegrationReport.rerunCheck('stripe/browser');

      const state =
        Drupal.IntegrationReport.browserStates.get('stripe/browser');
      expect(state).not.toBe(old);
      expect(state.finished).toBe(false);
      expect(state.steps).toEqual([]);

      jest.advanceTimersByTime(Drupal.IntegrationReport.BROWSER_TIMEOUT);
      expect(findCheck('stripe/browser').classList.contains('error')).toBe(
        true,
      );
      expect(findCheck('stripe/browser').textContent).toContain(
        'The check did not finish within 30 seconds.',
      );
      jest.useRealTimers();
    });

    test('runs every finished check of an integration again', function () {
      Drupal.IntegrationReport.statusReceived('pass', 'stripe/api', '', 1);
      Drupal.IntegrationReport.statusReceived('pass', 'stripe/browser', '', 1);
      const spy = jest.spyOn(Drupal.IntegrationReport, 'rerunCheck');

      Drupal.IntegrationReport.rerunIntegration('stripe');
      Drupal.IntegrationReport.rerunIntegration('missing');

      expect(spy).toHaveBeenCalledTimes(2);
      expect(spy).toHaveBeenCalledWith('stripe/api');
      expect(spy).toHaveBeenCalledWith('stripe/browser');
      expect(groupStatus('stripe')).toBe('Loading...');
      expect(
        findGroup('stripe').querySelector('[data-rerun-integration]').disabled,
      ).toBe(true);
      spy.mockRestore();
    });
  });

  describe('behaviors', function () {
    afterEach(function () {
      global.once.mockImplementation(() => []);
    });

    test('wires the toggles and the run buttons', function () {
      document.body.innerHTML = groupMarkup('stripe', [
        checkMarkup('stripe/a'),
      ]);
      global.once.mockImplementation(function (id, selector) {
        return Array.from(document.querySelectorAll(selector));
      });
      const rerunCheck = jest
        .spyOn(Drupal.IntegrationReport, 'rerunCheck')
        .mockImplementation(() => {});
      const rerunIntegration = jest
        .spyOn(Drupal.IntegrationReport, 'rerunIntegration')
        .mockImplementation(() => {});

      Drupal.behaviors.integrationReport.attach(document);

      checkToggle('stripe/a').click();
      expect(checkToggle('stripe/a').getAttribute('aria-expanded')).toBe(
        'true',
      );

      document.querySelector('[data-rerun-check]').disabled = false;
      document.querySelector('[data-rerun-check]').click();
      expect(rerunCheck).toHaveBeenCalledWith('stripe/a');

      document.querySelector('[data-rerun-integration]').disabled = false;
      document.querySelector('[data-rerun-integration]').click();
      expect(rerunIntegration).toHaveBeenCalledWith('stripe');

      rerunCheck.mockRestore();
      rerunIntegration.mockRestore();
    });

    // Builds a check row that the page rendered with a status.
    function renderedCheck(key, status) {
      return checkMarkup(key, `<iframe data-src="/check/${key}"></iframe>`)
        .replace(
          'class="integration-report-check warning"',
          `class="integration-report-check status-report-complete" data-status="${status}"`,
        )
        .replace(' disabled>', '>');
    }

    test('rolls up the statuses that the page rendered', function () {
      document.body.innerHTML = [
        groupMarkup('done', [renderedCheck('done/a', 'pass')]),
        groupMarkup('mixed', [
          renderedCheck('mixed/a', 'pass'),
          checkMarkup('mixed/b'),
        ]),
        groupMarkup('failed', [
          renderedCheck('failed/a', 'fail'),
          renderedCheck('failed/b', 'pass'),
        ]),
        groupMarkup('empty', []),
      ].join('');
      global.once.mockImplementation(function (id, selector) {
        return Array.from(document.querySelectorAll(selector));
      });

      Drupal.behaviors.integrationReport.attach(document);

      expect(groupStatus('done')).toBe('OK');
      expect(findGroup('done').classList.contains('ok')).toBe(true);
      expect(groupToggle('done').getAttribute('aria-expanded')).toBe('false');
      expect(
        findGroup('done').querySelector('[data-rerun-integration]').disabled,
      ).toBe(false);

      expect(groupStatus('mixed')).toBe('Loading...');
      expect(
        findGroup('mixed').querySelector('[data-rerun-integration]').disabled,
      ).toBe(true);

      expect(groupStatus('failed')).toBe('FAIL');
      expect(groupToggle('failed').getAttribute('aria-expanded')).toBe('true');
      expect(checkToggle('failed/a').getAttribute('aria-expanded')).toBe(
        'true',
      );
      expect(checkToggle('failed/b').getAttribute('aria-expanded')).toBe(
        'false',
      );

      expect(groupStatus('empty')).toBe('Loading...');
    });
  });

  describe('statusReceived() check keys', function () {
    test.each([
      ['an ampersand', 'health&status'],
      ['quotes', `say"hi'there`],
      ['angle brackets', '<b>integration</b>/check'],
      ['a slash', 'integration_a/check_b'],
      ['selector characters', 'a"] , [data-x="y'],
    ])('matches a check key with %s', function (name, reportId) {
      const row = document.createElement('div');
      row.setAttribute('data-status-result', reportId);
      row.className = 'warning';
      row.innerHTML =
        '<div class="status-report-message"></div><div class="status-report-response"></div>';
      const debug = document.createElement('div');
      debug.setAttribute('data-debug-result', reportId);
      debug.className = 'open';
      document.body.append(row, debug);

      Drupal.IntegrationReport.statusReceived('pass', reportId, '', 10);

      expect(row.classList.contains('status-report-complete')).toBe(true);
      expect(debug.classList.contains('open')).toBe(false);
    });
  });

  describe('message handler', function () {
    function postResult(data, origin) {
      window.dispatchEvent(
        new MessageEvent('message', {
          data,
          origin: origin ?? window.location.origin,
        }),
      );
    }

    beforeEach(function () {
      document.body.innerHTML = `
        <div data-status-result="report_a" class="warning">
          <div class="status-report-message"></div>
          <div class="status-report-response">Loading...</div>
        </div>`;
    });

    test.each([
      ['a same-origin result', {}, true],
      [
        'a result from another origin',
        { origin: 'https://evil.example' },
        false,
      ],
      ['a message of another type', { type: 'Other' }, false],
      ['a result for an unknown check', { id: 'report_b' }, false],
    ])('handles %s', function (name, overrides, expected) {
      const data = {
        type: 'IntegrationReportHandler',
        id: 'report_a',
        status: 'pass',
        message: '',
        time: 5,
        ...overrides,
      };

      postResult(data, overrides.origin);

      const row = document.querySelector('[data-status-result="report_a"]');
      expect(row.classList.contains('status-report-complete')).toBe(expected);
    });
  });
  describe('browser checks', function () {
    const KEY = 'stripe/checkout';

    function setupPage(settings = {}) {
      document.body.innerHTML = `
        <div data-status-result="${KEY}" class="warning">
          <div class="status-report-message"></div>
          <div class="status-report-response">Loading...</div>
        </div>
        <div data-status-result="other/check" class="warning">
          <div class="status-report-message"></div>
          <div class="status-report-response">Loading...</div>
        </div>
        <iframe data-browser-check="${KEY}"></iframe>
        <iframe data-browser-check="other/check"></iframe>`;

      window.drupalSettings = {
        integrationReport: {
          csrfToken: 'token-1',
          browserChecks: {
            [KEY]: {
              serverCalls: ['verify'],
              anyServerCall: false,
              slowAfter: 1000,
              ...settings,
            },
          },
        },
      };

      const frame = document.querySelector(`[data-browser-check="${KEY}"]`);
      frame.contentWindow.postMessage = jest.fn();

      return frame;
    }

    function send(frame, data, origin = 'null') {
      Drupal.IntegrationReport.handleMessage({
        origin,
        source: frame.contentWindow,
        data: { type: 'IntegrationReportBrowser', ...data },
      });
    }

    function step(id, status, extra = {}) {
      return {
        kind: 'step',
        id,
        label: `Step ${id}`,
        status,
        time: 10,
        ...extra,
      };
    }

    function row(key = KEY) {
      return Array.from(document.querySelectorAll('[data-status-result]')).find(
        (el) => el.dataset.statusResult === key,
      );
    }

    beforeEach(function () {
      Drupal.IntegrationReport.browserStates = new Map();
      global.fetch = jest.fn();
    });

    test('shows the steps and a pass after done', function () {
      const frame = setupPage();

      send(frame, step('sdk', 'pass'));
      send(frame, step('token', 'pass', { message: 'Created <b>tok</b>' }));
      send(frame, { kind: 'done' });

      expect(row().classList.contains('ok')).toBe(true);
      expect(row().querySelector('.status-report-response').textContent).toBe(
        'OK (20ms)',
      );
      const items = row().querySelectorAll('li.integration-report-step-pass');
      expect(items).toHaveLength(2);
      expect(items[1].textContent).toBe(
        'Passed Step token (10 ms)Created <b>tok</b>',
      );
      expect(row().querySelector('b')).toBeNull();
    });

    test('fails the check when a step fails', function () {
      const frame = setupPage();

      send(frame, step('sdk', 'fail', { message: 'No SDK.' }));
      send(frame, step('token', 'skipped'));
      send(frame, { kind: 'done' });

      expect(row().classList.contains('error')).toBe(true);
      expect(
        row().querySelectorAll('li.integration-report-step-skipped'),
      ).toHaveLength(1);
    });

    test('marks a slow check', function () {
      const frame = setupPage({ slowAfter: 15 });

      send(frame, step('sdk', 'pass'));
      send(frame, step('token', 'pass'));
      send(frame, { kind: 'done' });

      expect(row().classList.contains('warning')).toBe(true);
      expect(row().querySelector('.status-report-response').textContent).toBe(
        'SLOW (20ms)',
      );
    });

    test('fails a check that reports no steps', function () {
      const frame = setupPage();

      send(frame, { kind: 'done' });

      expect(row().classList.contains('error')).toBe(true);
      expect(row().textContent).toContain('The script reported no steps.');
    });

    test('normalises step data', function () {
      const frame = setupPage();

      send(frame, step('a', 'maybe'));
      send(frame, step('a', 'pass'));
      send(frame, step('b', 'pass', { time: 'slow', message: undefined }));
      send(frame, step('c', 'pass', { time: -5, label: 'x'.repeat(300) }));
      send(frame, { kind: 'done' });

      const items = row().querySelectorAll('li');
      expect(items).toHaveLength(3);
      expect(items[0].classList.contains('integration-report-step-fail')).toBe(
        true,
      );
      expect(items[1].textContent).toBe('Passed Step b (0 ms)');
      expect(items[2].textContent).toContain(`${'x'.repeat(200)} (0 ms)`);
      expect(items[2].textContent).not.toContain('x'.repeat(201));
    });

    test('accepts at most the step limit', function () {
      const frame = setupPage();

      for (let i = 0; i < Drupal.IntegrationReport.BROWSER_MAX_STEPS + 5; i++) {
        send(frame, step(`s${i}`, 'pass', { time: 0 }));
      }
      send(frame, { kind: 'done' });

      expect(row().querySelectorAll('li')).toHaveLength(
        Drupal.IntegrationReport.BROWSER_MAX_STEPS,
      );
    });

    test('fails the check when a dropped step fails', function () {
      const frame = setupPage();

      send(frame, step('script', 'pass'));
      send(frame, step('script', 'fail', { message: 'Uncaught error.' }));
      send(frame, { kind: 'done' });

      expect(row().classList.contains('error')).toBe(true);
      expect(row().textContent).toContain(
        'A step failed after the step limit or with an ID that was already used.',
      );
    });

    test('fails the check when a step past the limit fails', function () {
      const frame = setupPage();

      for (let i = 0; i < Drupal.IntegrationReport.BROWSER_MAX_STEPS; i++) {
        send(frame, step(`s${i}`, 'pass', { time: 0 }));
      }
      send(frame, step('late', 'fail'));
      send(frame, step('later', 'pass'));
      send(frame, { kind: 'done' });

      expect(row().classList.contains('error')).toBe(true);
      expect(
        row().querySelectorAll('li.integration-report-step-fail'),
      ).toHaveLength(1);
    });

    test.each([
      ['the page origin', { origin: window.location.origin }],
      ['another origin', { origin: 'https://attacker.example' }],
      ['an unknown window', { source: {} }],
      ['no source', { source: null }],
    ])('ignores a message from %s', function (name, overrides) {
      const frame = setupPage();

      Drupal.IntegrationReport.handleMessage({
        origin: 'null',
        source: frame.contentWindow,
        data: { type: 'IntegrationReportBrowser', kind: 'done' },
        ...overrides,
      });

      expect(row().classList.contains('warning')).toBe(true);
      expect(row().classList.contains('status-report-complete')).toBe(false);
    });

    test('takes the check from the sending frame, never from the message', function () {
      const frame = setupPage();

      send(frame, step('forged', 'pass', { check: 'other/check' }));
      send(frame, { kind: 'done', check: 'other/check' });

      expect(row().classList.contains('ok')).toBe(true);
      expect(row('other/check').classList.contains('warning')).toBe(true);
    });

    test('ignores a frame whose check has no settings', function () {
      setupPage();
      const other = document.querySelector(
        '[data-browser-check="other/check"]',
      );

      send(other, { kind: 'done' });

      expect(
        row('other/check').classList.contains('status-report-complete'),
      ).toBe(false);
    });

    test('ignores messages after done', function () {
      const frame = setupPage();

      send(frame, step('sdk', 'pass'));
      send(frame, { kind: 'done' });
      send(frame, step('late', 'fail'));
      send(frame, { kind: 'done' });

      expect(row().classList.contains('ok')).toBe(true);
      expect(row().querySelectorAll('li')).toHaveLength(1);
    });

    test('fails a check that does not finish in time', function () {
      jest.useFakeTimers();
      const frame = setupPage();

      Drupal.IntegrationReport.startBrowserTimer(KEY);
      send(frame, step('sdk', 'pass'));
      jest.advanceTimersByTime(Drupal.IntegrationReport.BROWSER_TIMEOUT);

      expect(row().classList.contains('error')).toBe(true);
      expect(row().textContent).toContain(
        'The check did not finish within 30 seconds.',
      );
      jest.useRealTimers();
    });

    test('does not fail a finished check when the timer ends', function () {
      jest.useFakeTimers();
      const frame = setupPage();

      Drupal.IntegrationReport.startBrowserTimer(KEY);
      send(frame, step('sdk', 'pass'));
      send(frame, { kind: 'done' });
      jest.advanceTimersByTime(Drupal.IntegrationReport.BROWSER_TIMEOUT);

      expect(row().classList.contains('ok')).toBe(true);
      jest.useRealTimers();
    });

    test('forwards a listed server call and posts the answer back', async function () {
      const frame = setupPage();
      global.fetch.mockResolvedValue({
        ok: true,
        json: () => Promise.resolve({ valid: true }),
      });

      await Drupal.IntegrationReport.serverCall(
        frame,
        KEY,
        window.drupalSettings.integrationReport.browserChecks[KEY],
        { requestId: 7, name: 'verify', payload: { token: 'tok' } },
      );

      expect(global.fetch).toHaveBeenCalledWith(
        '/admin/reports/integrations/stripe/checkout/server-call/verify',
        expect.objectContaining({
          method: 'POST',
          credentials: 'same-origin',
          body: '{"token":"tok"}',
          headers: expect.objectContaining({ 'X-CSRF-Token': 'token-1' }),
        }),
      );
      expect(frame.contentWindow.postMessage).toHaveBeenCalledWith(
        {
          type: 'IntegrationReportBrowser',
          kind: 'serverCallResult',
          requestId: 7,
          ok: true,
          result: { valid: true },
        },
        '*',
      );
    });

    test('encodes the parts of the check key in the URL', async function () {
      const frame = setupPage({ anyServerCall: true });
      global.fetch.mockResolvedValue({
        ok: true,
        json: () => Promise.resolve({}),
      });

      await Drupal.IntegrationReport.serverCall(
        frame,
        'derived:one/checkout',
        { anyServerCall: true },
        { requestId: 1, name: 'any_name', payload: 'not an object' },
      );

      expect(global.fetch).toHaveBeenCalledWith(
        '/admin/reports/integrations/derived%3Aone/checkout/server-call/any_name',
        expect.objectContaining({ body: '{}' }),
      );
    });

    test.each([
      ['an unlisted name', { name: 'refund' }],
      ['an invalid name', { name: 'Verify/../x' }],
    ])('rejects %s without a request', async function (label, data) {
      const frame = setupPage();

      await Drupal.IntegrationReport.serverCall(
        frame,
        KEY,
        window.drupalSettings.integrationReport.browserChecks[KEY],
        { requestId: 2, ...data },
      );

      expect(global.fetch).not.toHaveBeenCalled();
      expect(frame.contentWindow.postMessage).toHaveBeenCalledWith(
        expect.objectContaining({
          ok: false,
          error: 'The check has no such server call.',
        }),
        '*',
      );
    });

    test('posts the error of a failed server call', async function () {
      const frame = setupPage();
      global.fetch.mockResolvedValue({
        ok: false,
        json: () => Promise.resolve({ error: 'The server call failed.' }),
      });

      await Drupal.IntegrationReport.serverCall(
        frame,
        KEY,
        window.drupalSettings.integrationReport.browserChecks[KEY],
        { requestId: 3, name: 'verify' },
      );

      expect(frame.contentWindow.postMessage).toHaveBeenCalledWith(
        expect.objectContaining({
          ok: false,
          error: 'The server call failed.',
        }),
        '*',
      );
    });

    test('posts a generic error when the request fails', async function () {
      const frame = setupPage();
      global.fetch.mockRejectedValue(new Error('Network down with secret'));

      await Drupal.IntegrationReport.serverCall(
        frame,
        KEY,
        window.drupalSettings.integrationReport.browserChecks[KEY],
        { requestId: 4, name: 'verify' },
      );

      expect(frame.contentWindow.postMessage).toHaveBeenCalledWith(
        expect.objectContaining({
          ok: false,
          error: 'The server call failed.',
        }),
        '*',
      );
    });

    test('routes a server call message to the forwarder', function () {
      const frame = setupPage();
      const spy = jest
        .spyOn(Drupal.IntegrationReport, 'serverCall')
        .mockResolvedValue(undefined);

      send(frame, { kind: 'serverCall', requestId: 5, name: 'verify' });

      expect(spy).toHaveBeenCalledWith(
        frame,
        KEY,
        window.drupalSettings.integrationReport.browserChecks[KEY],
        expect.objectContaining({ requestId: 5, name: 'verify' }),
      );
      spy.mockRestore();
    });

    test('forwards at most the server call limit', function () {
      const frame = setupPage();
      const spy = jest
        .spyOn(Drupal.IntegrationReport, 'serverCall')
        .mockResolvedValue(undefined);
      const limit = Drupal.IntegrationReport.BROWSER_MAX_SERVER_CALLS;

      for (let i = 1; i <= limit + 2; i++) {
        send(frame, { kind: 'serverCall', requestId: i, name: 'verify' });
      }

      expect(spy).toHaveBeenCalledTimes(limit);
      expect(frame.contentWindow.postMessage).toHaveBeenCalledTimes(2);
      expect(frame.contentWindow.postMessage).toHaveBeenLastCalledWith(
        {
          type: 'IntegrationReportBrowser',
          kind: 'serverCallResult',
          requestId: limit + 2,
          ok: false,
          error: 'The check made too many server calls.',
        },
        '*',
      );
      spy.mockRestore();
    });

    test('starts a timer for each browser frame once', function () {
      setupPage();
      const spy = jest
        .spyOn(Drupal.IntegrationReport, 'startBrowserTimer')
        .mockImplementation(() => {});
      global.once.mockImplementation(function (id, selector) {
        return id === 'integration-report-browser'
          ? Array.from(document.querySelectorAll(selector))
          : [];
      });

      Drupal.behaviors.integrationReport.attach(document);

      expect(spy).toHaveBeenCalledTimes(2);
      expect(spy).toHaveBeenCalledWith(KEY);
      spy.mockRestore();
      global.once.mockImplementation(() => []);
    });
  });
});
