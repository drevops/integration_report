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
    function setupRow(reportId, withDebug) {
      const debugMarkup = withDebug
        ? `<div data-debug-result="${reportId}" class="open"></div>`
        : '';
      document.body.innerHTML = `
        <div data-status-result="${reportId}" class="warning">
          <div class="ajax-progress"><div class="throbber"></div></div>
          <div class="status-report-message"></div>
          <div class="status-report-response">Loading...</div>
        </div>
        ${debugMarkup}
      `;
    }

    test('marks row as ok when passed and time below threshold', function () {
      setupRow('Test', true);
      Drupal.IntegrationReport.statusReceived('pass', 'Test', '<p>ok</p>', 120);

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
      Drupal.IntegrationReport.statusReceived('pass', 'Test', '', 50);

      const debug = document.querySelector('[data-debug-result="Test"]');
      expect(debug.classList.contains('open')).toBe(false);
    });

    test('marks row as error and opens it on failure', function () {
      setupRow('Test', true);
      const debug = document.querySelector('[data-debug-result="Test"]');
      debug.classList.remove('open');

      Drupal.IntegrationReport.statusReceived('fail', 'Test', 'oops', 75);

      const row = document.querySelector('[data-status-result="Test"]');
      expect(row.classList.contains('error')).toBe(true);
      expect(row.classList.contains('open')).toBe(true);
      expect(row.classList.contains('warning')).toBe(false);
      expect(row.querySelector('.status-report-response').textContent).toBe(
        'FAIL (75ms)',
      );
      expect(debug.classList.contains('open')).toBe(true);
    });

    test('keeps row in warning state for a slow check', function () {
      setupRow('Test', false);
      Drupal.IntegrationReport.statusReceived('slow', 'Test', '', 12000);

      const row = document.querySelector('[data-status-result="Test"]');
      expect(row.classList.contains('ok')).toBe(false);
      expect(row.classList.contains('error')).toBe(false);
      expect(row.classList.contains('warning')).toBe(true);
      expect(row.classList.contains('status-report-complete')).toBe(true);
      expect(row.querySelector('.status-report-response').textContent).toBe(
        'SLOW (12000ms)',
      );
    });

    test.each([
      ['an unknown status', 'maybe'],
      ['no status', undefined],
    ])('treats %s as a failure', function (name, status) {
      setupRow('Test', false);
      Drupal.IntegrationReport.statusReceived(status, 'Test', '', 5);

      const row = document.querySelector('[data-status-result="Test"]');
      expect(row.classList.contains('error')).toBe(true);
      expect(row.classList.contains('ok')).toBe(false);
    });

    test('returns silently when target row is missing', function () {
      expect(function () {
        Drupal.IntegrationReport.statusReceived('pass', 'NotInDom', '', 100);
      }).not.toThrow();
    });

    test('removes the throbber after completion', function () {
      setupRow('Test', false);
      expect(document.querySelector('.ajax-progress')).not.toBeNull();

      Drupal.IntegrationReport.statusReceived('pass', 'Test', '', 100);

      expect(document.querySelector('.ajax-progress')).toBeNull();
    });

    test('inserts a sanitized message into the message element', function () {
      setupRow('Test', false);

      Drupal.IntegrationReport.statusReceived(
        'pass',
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
});
