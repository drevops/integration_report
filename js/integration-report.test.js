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

  describe('statusReceived()', function () {
    function setupRow(className, withDebug) {
      const debugMarkup = withDebug
        ? `<div data-debug-result="${className}" class="open"></div>`
        : '';
      document.body.innerHTML = `
        <div data-status-result="${className}" class="warning">
          <div class="ajax-progress"><div class="throbber"></div></div>
          <div class="status-report-message"></div>
          <div class="status-report-response">Loading...</div>
        </div>
        ${debugMarkup}
      `;
    }

    test('marks row as ok when passed and time below threshold', function () {
      setupRow('Test', true);
      Drupal.IntegrationReport.statusReceived(true, 'Test', '<p>ok</p>', 120);

      const row = document.querySelector('[data-status-result="Test"]');
      expect(row.classList.contains('ok')).toBe(true);
      expect(row.classList.contains('warning')).toBe(false);
      expect(row.classList.contains('status-report-complete')).toBe(true);
      expect(row.querySelector('.status-report-response').textContent).toBe(
        'OK (120ms)',
      );
    });

    test('closes the debug section on success', function () {
      setupRow('Test', true);
      Drupal.IntegrationReport.statusReceived(true, 'Test', '', 50);

      const debug = document.querySelector('[data-debug-result="Test"]');
      expect(debug.classList.contains('open')).toBe(false);
    });

    test('marks row as error and opens it on failure', function () {
      setupRow('Test', true);
      const debug = document.querySelector('[data-debug-result="Test"]');
      debug.classList.remove('open');

      Drupal.IntegrationReport.statusReceived(false, 'Test', 'oops', 75);

      const row = document.querySelector('[data-status-result="Test"]');
      expect(row.classList.contains('error')).toBe(true);
      expect(row.classList.contains('open')).toBe(true);
      expect(row.classList.contains('warning')).toBe(false);
      expect(row.querySelector('.status-report-response').textContent).toBe(
        'FAIL (75ms)',
      );
      expect(debug.classList.contains('open')).toBe(true);
    });

    test('keeps row in warning state when time exceeds threshold', function () {
      setupRow('Test', false);
      Drupal.IntegrationReport.statusReceived(
        true,
        'Test',
        '',
        Drupal.IntegrationReport.FAILURE_THRESHOLD + 1,
      );

      const row = document.querySelector('[data-status-result="Test"]');
      expect(row.classList.contains('ok')).toBe(false);
      expect(row.classList.contains('warning')).toBe(true);
    });

    test('returns silently when target row is missing', function () {
      expect(function () {
        Drupal.IntegrationReport.statusReceived(true, 'NotInDom', '', 100);
      }).not.toThrow();
    });

    test('removes the throbber after completion', function () {
      setupRow('Test', false);
      expect(document.querySelector('.ajax-progress')).not.toBeNull();

      Drupal.IntegrationReport.statusReceived(true, 'Test', '', 100);

      expect(document.querySelector('.ajax-progress')).toBeNull();
    });

    test('inserts a sanitized message into the message element', function () {
      setupRow('Test', false);

      Drupal.IntegrationReport.statusReceived(
        true,
        'Test',
        '<ul><li>safe</li></ul><script>window.xss=true</script>',
        100,
      );

      const messageHtml = document.querySelector(
        '.status-report-message',
      ).innerHTML;
      expect(messageHtml).toContain('<ul>');
      expect(messageHtml).toContain('safe');
      expect(messageHtml).not.toContain('<script');
      expect(messageHtml).not.toContain('window.xss=true');
    });

    test('keeps a failure when a passing result follows', function () {
      setupRow('Test', false);

      Drupal.IntegrationReport.statusReceived(false, 'Test', 'first', 75);
      Drupal.IntegrationReport.statusReceived(true, 'Test', 'second', 20);

      const row = document.querySelector('[data-status-result="Test"]');
      expect(row.classList.contains('error')).toBe(true);
      expect(row.classList.contains('ok')).toBe(false);
      expect(row.querySelector('.status-report-response').textContent).toBe(
        'FAIL (75ms)',
      );
      expect(row.querySelector('.status-report-message').textContent).toBe(
        'firstsecond',
      );
    });

    test('returns a fast pass to warning when a slow pass follows', function () {
      setupRow('Test', false);

      Drupal.IntegrationReport.statusReceived(true, 'Test', '', 5);
      Drupal.IntegrationReport.statusReceived(
        true,
        'Test',
        '',
        Drupal.IntegrationReport.FAILURE_THRESHOLD,
      );

      const row = document.querySelector('[data-status-result="Test"]');
      expect(row.classList.contains('ok')).toBe(false);
      expect(row.classList.contains('warning')).toBe(true);
      expect(row.querySelector('.status-report-response').textContent).toBe(
        ` (${Drupal.IntegrationReport.FAILURE_THRESHOLD}ms)`,
      );
    });

    test('replaces a pass when a failing result follows', function () {
      setupRow('Test', false);

      Drupal.IntegrationReport.statusReceived(true, 'Test', '', 20);
      Drupal.IntegrationReport.statusReceived(false, 'Test', '', 75);

      const row = document.querySelector('[data-status-result="Test"]');
      expect(row.classList.contains('error')).toBe(true);
      expect(row.classList.contains('ok')).toBe(false);
      expect(row.querySelector('.status-report-response').textContent).toBe(
        'FAIL (75ms)',
      );
    });
  });

  describe('handleMessage()', function () {
    function setupPage() {
      document.body.innerHTML = `
        <div data-status-result="Own" class="warning">
          <div class="status-report-message"></div>
          <div class="status-report-response">Loading...</div>
        </div>
        <div data-status-result="Other" class="warning">
          <div class="status-report-message"></div>
          <div class="status-report-response">Loading...</div>
        </div>
        <iframe data-report-sandbox="Own"></iframe>
        <iframe data-report-sandbox="Other"></iframe>
      `;

      return {
        own: document.querySelector('[data-report-sandbox="Own"]'),
        other: document.querySelector('[data-report-sandbox="Other"]'),
      };
    }

    function row(className) {
      return document.querySelector(`[data-status-result="${className}"]`);
    }

    function sandboxMessage(frame, data) {
      return {
        origin: 'null',
        source: frame.contentWindow,
        data: { type: 'IntegrationReportSandbox', ...data },
      };
    }

    beforeEach(function () {
      Drupal.IntegrationReport.reportedFrames = new WeakSet();
    });

    test('accepts a callback result from the page origin', function () {
      setupPage();

      Drupal.IntegrationReport.handleMessage({
        origin: window.location.origin,
        data: {
          type: 'IntegrationReportHandler',
          success: true,
          class: 'Own',
          message: '<ul><li>done</li></ul>',
          time: 10,
        },
      });

      expect(row('Own').classList.contains('ok')).toBe(true);
    });

    test('ignores a callback result from another origin', function () {
      setupPage();

      ['null', 'https://attacker.example'].forEach(function (origin) {
        Drupal.IntegrationReport.handleMessage({
          origin,
          data: {
            type: 'IntegrationReportHandler',
            success: true,
            class: 'Own',
            message: '',
            time: 10,
          },
        });
      });

      expect(row('Own').classList.contains('warning')).toBe(true);
    });

    test('ignores messages without object data or a known type', function () {
      setupPage();

      [null, undefined, 'IntegrationReportSandbox', 42, { type: 'x' }].forEach(
        function (data) {
          expect(function () {
            Drupal.IntegrationReport.handleMessage({
              origin: window.location.origin,
              data,
            });
          }).not.toThrow();
        },
      );

      expect(row('Own').classList.contains('warning')).toBe(true);
    });

    test('applies a script result to the row of the sending frame', function () {
      const frames = setupPage();

      Drupal.IntegrationReport.handleMessage(
        sandboxMessage(frames.own, {
          success: true,
          messages: ['Script ran.'],
          time: 5,
        }),
      );

      expect(row('Own').classList.contains('ok')).toBe(true);
      expect(
        row('Own').querySelector('.status-report-response').textContent,
      ).toBe('OK (5ms)');
      expect(
        row('Own').querySelector('.status-report-message .item-list > ul > li')
          .textContent,
      ).toBe('Script ran.');
      expect(row('Other').classList.contains('warning')).toBe(true);
    });

    test('ignores a class name in a script result', function () {
      const frames = setupPage();

      Drupal.IntegrationReport.handleMessage(
        sandboxMessage(frames.own, {
          success: true,
          class: 'Other',
          messages: ['Forged'],
          time: 5,
        }),
      );

      expect(row('Other').classList.contains('warning')).toBe(true);
      expect(row('Other').textContent).not.toContain('Forged');
      expect(row('Own').textContent).toContain('Forged');
    });

    test('ignores a script result that does not come from the null origin', function () {
      const frames = setupPage();

      [window.location.origin, 'https://attacker.example'].forEach(
        function (origin) {
          Drupal.IntegrationReport.handleMessage({
            ...sandboxMessage(frames.own, { success: true, time: 5 }),
            origin,
          });
        },
      );

      expect(row('Own').classList.contains('warning')).toBe(true);
    });

    test('ignores a script result from a window that is not a report frame', function () {
      setupPage();

      [window, null, {}].forEach(function (source) {
        Drupal.IntegrationReport.handleMessage({
          origin: 'null',
          source,
          data: { type: 'IntegrationReportSandbox', success: true, time: 5 },
        });
      });

      expect(row('Own').classList.contains('warning')).toBe(true);
      expect(row('Other').classList.contains('warning')).toBe(true);
    });

    test('accepts only the first script result of a frame', function () {
      const frames = setupPage();

      Drupal.IntegrationReport.handleMessage(
        sandboxMessage(frames.own, { success: true, messages: ['1'], time: 5 }),
      );
      Drupal.IntegrationReport.handleMessage(
        sandboxMessage(frames.own, {
          success: false,
          messages: ['2'],
          time: 5,
        }),
      );

      expect(row('Own').classList.contains('ok')).toBe(true);
      expect(row('Own').querySelectorAll('li')).toHaveLength(1);
    });

    test('shows script messages as text', function () {
      const frames = setupPage();

      Drupal.IntegrationReport.handleMessage(
        sandboxMessage(frames.own, {
          success: false,
          messages: ['<img src=x onerror="window.xss=true">', 7],
          time: 5,
        }),
      );

      const items = row('Own').querySelectorAll('li');
      expect(row('Own').querySelector('img')).toBeNull();
      expect(items).toHaveLength(2);
      expect(items[0].textContent).toBe(
        '<img src=x onerror="window.xss=true">',
      );
      expect(items[1].textContent).toBe('7');
    });

    test('treats only a boolean true as success', function () {
      const frames = setupPage();

      Drupal.IntegrationReport.handleMessage(
        sandboxMessage(frames.own, { success: 'true', time: 5 }),
      );

      expect(row('Own').classList.contains('error')).toBe(true);
    });

    test('replaces an invalid time with 0', function () {
      const frames = setupPage();

      Drupal.IntegrationReport.handleMessage(
        sandboxMessage(frames.own, { success: true, time: 'slow' }),
      );
      Drupal.IntegrationReport.handleMessage(
        sandboxMessage(frames.other, { success: true, time: -10 }),
      );

      expect(
        row('Own').querySelector('.status-report-response').textContent,
      ).toBe('OK (0ms)');
      expect(
        row('Other').querySelector('.status-report-response').textContent,
      ).toBe('OK (0ms)');
    });

    test('accepts a result without messages', function () {
      const frames = setupPage();

      Drupal.IntegrationReport.handleMessage(
        sandboxMessage(frames.own, {
          success: true,
          messages: 'none',
          time: 5,
        }),
      );

      expect(row('Own').classList.contains('ok')).toBe(true);
      expect(row('Own').querySelector('ul')).toBeNull();
    });
  });
});
