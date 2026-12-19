/**
 * @file
 * Integration Report response handlers.
 *
 * phpcs:disable Generic.PHP.UpperCaseConstant.Found.
 */

(function integrationReport() {
  /**
   * Integration Report helpers.
   */
  Drupal.IntegrationReport = Drupal.IntegrationReport || {
    // Tags allowed through sanitization.
    ALLOWED_TAGS: [
      'ul',
      'ol',
      'li',
      'strong',
      'em',
      'b',
      'i',
      'br',
      'div',
      'span',
      'p',
      'a',
      'dl',
      'dt',
      'dd',
      'h3',
      'h4',
      'h5',
      'h6',
    ],

    // Attributes allowed on specific tags.
    ALLOWED_ATTRS: {
      a: ['href', 'title'],
      span: ['class'],
      div: ['class'],
      li: ['class'],
      ul: ['class'],
      ol: ['class'],
    },

    /**
     * Sanitize HTML string by removing dangerous elements and attributes.
     *
     * Preserves safe HTML tags (lists, emphasis, links) while stripping
     * scripts, event handlers, and other XSS vectors.
     *
     * @param {string} html  - The HTML string to sanitize.
     * @return {string} The sanitized HTML string.
     */
    sanitizeHtml(html) {
      // Parse into a document without a browsing context, so images in the
      // markup do not load and their 'onerror' handlers never run.
      const container = document.implementation.createHTMLDocument('').body;
      container.innerHTML = String(html);

      const allowedTags = this.ALLOWED_TAGS;
      const allowedAttrs = this.ALLOWED_ATTRS;

      // Read the scheme through the URL parser, so it matches the scheme the
      // browser follows after stripping tabs, newlines and control characters.
      function isSafeUrl(url) {
        try {
          const { protocol } = new URL(url, document.baseURI);
          return !/^(data|javascript|vbscript):$/.test(protocol);
        } catch {
          return false;
        }
      }

      function clean(node) {
        const children = Array.from(node.childNodes);
        for (let i = 0; i < children.length; i++) {
          const child = children[i];

          if (child.nodeType === Node.TEXT_NODE) {
            // Keep text nodes as-is.
          } else if (child.nodeType !== Node.ELEMENT_NODE) {
            // Remove non-element, non-text nodes (comments, etc.).
            node.removeChild(child);
          } else {
            const tag = child.nodeName.toLowerCase();

            if (allowedTags.indexOf(tag) === -1) {
              // Remove disallowed tags entirely (including their children for
              // dangerous tags like script/style).
              const dangerous = [
                'script',
                'style',
                'iframe',
                'object',
                'embed',
                'form',
                'input',
                'textarea',
                'select',
                'button',
              ];
              if (dangerous.indexOf(tag) !== -1) {
                node.removeChild(child);
              } else {
                // For non-dangerous but unallowed tags, keep text content.
                while (child.firstChild) {
                  node.insertBefore(child.firstChild, child);
                }
                node.removeChild(child);
              }
              // Re-process since DOM changed.
              clean(node);
              return;
            }

            // Remove all attributes except those explicitly allowed.
            const tagAllowed = allowedAttrs[tag] || [];
            const attrs = Array.from(child.attributes);
            for (let j = 0; j < attrs.length; j++) {
              if (tagAllowed.indexOf(attrs[j].name) === -1) {
                child.removeAttribute(attrs[j].name);
              }
            }

            // Sanitize href to prevent dangerous URL schemes.
            if (
              child.hasAttribute('href') &&
              !isSafeUrl(child.getAttribute('href'))
            ) {
              child.removeAttribute('href');
            }

            clean(child);
          }
        }
      }

      clean(container);

      return container.innerHTML;
    },

    // The text, the row class and the rank of each check status, from best to
    // worst. Only the page renders 'skipped', for a schedule-only check that
    // has no scheduled result.
    STATUSES: {
      pass: { label: 'OK', className: 'ok', rank: 0 },
      skipped: { label: 'Not run yet', className: '', rank: 1 },
      slow: { label: 'SLOW', className: 'warning', rank: 2 },
      fail: { label: 'FAIL', className: 'error', rank: 3 },
    },

    // The statuses that a check frame can post.
    POSTED_STATUSES: ['pass', 'slow', 'fail'],

    /**
     * Find the element whose data attribute equals a value.
     *
     * Compares attribute values directly, so a value with selector or HTML
     * special characters still matches its element.
     *
     * @param {string}  attribute  - The data attribute, such as 'statusResult'.
     * @param {string}  value      - The value.
     * @param {Element} [root]     - The element to search in.
     * @return {Element | undefined} The element.
     */
    findByData(attribute, value, root = document) {
      const name = attribute.replace(/[A-Z]/g, (c) => `-${c.toLowerCase()}`);

      return Array.from(root.querySelectorAll(`[data-${name}]`)).find(
        (el) => el.dataset[attribute] === String(value),
      );
    },

    /**
     * Show or hide the region that a toggle button controls.
     *
     * @param {Element} button    - The button with 'aria-controls'.
     * @param {boolean} expanded  - Whether to show the region.
     */
    setExpanded(button, expanded) {
      if (!button) {
        return;
      }

      button.setAttribute('aria-expanded', expanded ? 'true' : 'false');

      const region = document.getElementById(
        button.getAttribute('aria-controls'),
      );

      if (region) {
        region.hidden = !expanded;
      }
    },

    /**
     * Flip the region that a toggle button controls.
     *
     * @param {Element} button  - The button with 'aria-controls'.
     */
    toggle(button) {
      this.setExpanded(button, button.getAttribute('aria-expanded') !== 'true');
    },

    /**
     * Returns the toggle button in the header of a check or an integration.
     *
     * @param {Element} element  - The check or the integration.
     * @return {Element | null} The button.
     */
    headerToggle(element) {
      return element.querySelector(
        ':scope > .integration-report-check__header .integration-report-toggle, :scope > .integration-report-integration__header .integration-report-toggle',
      );
    },

    /**
     * Show a check result in its row and its integration heading.
     *
     * @param {string} status   - The check status: 'pass', 'slow' or 'fail'.
     * @param {string} checkId  - The integration plugin ID and the check ID,
     *                          joined by '/'.
     * @param {string} message  - The step results, as an HTML list.
     * @param {number} time     - The time the steps took, in milliseconds.
     */
    statusReceived(status, checkId, message, time) {
      const id = String(checkId);
      const statusRow = this.findByData('statusResult', id);
      const statusDebug = this.findByData('debugResult', id);

      if (!statusRow) {
        return;
      }

      const key = this.POSTED_STATUSES.includes(status) ? status : 'fail';
      const definition = this.STATUSES[key];

      statusRow.classList.remove('warning', 'ok', 'error');
      statusRow.classList.add('status-report-complete', definition.className);
      statusRow.dataset.status = key;

      if (statusDebug) {
        statusDebug.classList.toggle('open', key === 'fail');
      }

      const responseEl = statusRow.querySelector('.status-report-response');
      if (responseEl) {
        responseEl.textContent = `${definition.label} (${Number(time)}ms)`;
      }

      const messageEl = statusRow.querySelector('.status-report-message');
      if (messageEl) {
        messageEl.replaceChildren();
        messageEl.insertAdjacentHTML('beforeend', this.sanitizeHtml(message));
      }

      const rerun = statusRow.querySelector('[data-rerun-check]');
      if (rerun) {
        rerun.disabled = false;
      }

      const group = statusRow.closest('[data-integration]');

      if (key === 'fail') {
        this.setExpanded(this.headerToggle(statusRow), true);

        if (group) {
          this.setExpanded(this.headerToggle(group), true);
        }
      }

      this.updateIntegration(group);
    },

    /**
     * Show the worst status of an integration's checks in its heading.
     *
     * A failed check fails the integration at once. Otherwise the heading shows
     * 'Loading...' until every check has a result.
     *
     * @param {Element | null} group  - The integration element.
     */
    updateIntegration(group) {
      if (!group) {
        return;
      }

      const checks = Array.from(group.querySelectorAll('[data-status-result]'));

      if (checks.length === 0) {
        return;
      }

      const done = checks.filter((check) =>
        check.classList.contains('status-report-complete'),
      );
      const worst = done.reduce(
        (current, check) =>
          this.STATUSES[check.dataset.status].rank > this.STATUSES[current].rank
            ? check.dataset.status
            : current,
        'pass',
      );
      const pending = done.length < checks.length;
      const status = pending && worst !== 'fail' ? 'pending' : worst;

      group.classList.remove('warning', 'ok', 'error');
      group.dataset.status = status;

      if (status !== 'pending' && this.STATUSES[status].className !== '') {
        group.classList.add(this.STATUSES[status].className);
      }

      const statusEl = group.querySelector(
        '.integration-report-integration__header .integration-report-status',
      );
      if (statusEl) {
        statusEl.textContent =
          status === 'pending' ? 'Loading...' : this.STATUSES[status].label;
      }

      const rerun = group.querySelector('[data-rerun-integration]');
      if (rerun) {
        rerun.disabled = pending;
      }
    },

    /**
     * Show the statuses that the page rendered in an integration's heading.
     *
     * A check that doesn't run on page load starts with its last scheduled
     * result, so no frame reports it. A failed one expands as if it had.
     *
     * @param {Element} group  - The integration element.
     */
    initIntegration(group) {
      const failed = Array.from(
        group.querySelectorAll('[data-status-result][data-status="fail"]'),
      );

      failed.forEach((row) => this.setExpanded(this.headerToggle(row), true));

      if (failed.length > 0) {
        this.setExpanded(this.headerToggle(group), true);
      }

      this.updateIntegration(group);
    },

    /**
     * Run a finished check again without reloading the page.
     *
     * A check that is still running is left alone, so a result of the earlier
     * run can't land in the new one.
     *
     * @param {string} key  - The check key.
     */
    rerunCheck(key) {
      const row = this.findByData('statusResult', key);
      const debug = this.findByData('debugResult', key);
      const frame = debug ? debug.querySelector('iframe') : null;

      if (!row || !frame || !row.classList.contains('status-report-complete')) {
        return;
      }

      row.classList.remove('status-report-complete', 'ok', 'error');
      row.classList.add('warning');
      delete row.dataset.status;
      debug.classList.remove('open');

      const responseEl = row.querySelector('.status-report-response');
      if (responseEl) {
        responseEl.textContent = 'Loading...';
      }

      const messageEl = row.querySelector('.status-report-message');
      if (messageEl) {
        messageEl.replaceChildren();
      }

      const rerun = row.querySelector('[data-rerun-check]');
      if (rerun) {
        rerun.disabled = true;
      }

      if (frame.dataset.browserCheck !== undefined) {
        const state = this.browserStates.get(key);

        if (state) {
          clearTimeout(state.timer);
        }

        this.browserStates.delete(key);
        this.startBrowserTimer(key);
      }

      // Setting 'src', even to the same URL, loads the frame again. The frame
      // of a check that doesn't run on page load has only 'data-src'.
      frame.setAttribute('src', frame.getAttribute('src') ?? frame.dataset.src);

      this.updateIntegration(row.closest('[data-integration]'));
    },

    /**
     * Run every finished check of an integration again.
     *
     * @param {string} integrationId  - The integration plugin ID.
     */
    rerunIntegration(integrationId) {
      const group = this.findByData('integration', integrationId);

      if (!group) {
        return;
      }

      group.querySelectorAll('[data-status-result]').forEach((row) => {
        this.rerunCheck(row.dataset.statusResult);
      });
    },
    // The postMessage type of the frames of browser checks.
    BROWSER_MESSAGE_TYPE: 'IntegrationReportBrowser',

    // A browser check that sends no 'done' within this many milliseconds
    // fails.
    BROWSER_TIMEOUT: 30000,

    // The most steps that the page accepts from 1 browser check.
    BROWSER_MAX_STEPS: 100,

    // The most server calls that the page forwards for 1 browser check.
    BROWSER_MAX_SERVER_CALLS: 20,

    // The state of each browser check, keyed by check key.
    browserStates: new Map(),

    /**
     * Handle a postMessage on the report page.
     *
     * A server check result is accepted only from the page origin. A browser
     * check message is accepted only from that check's sandboxed frame.
     *
     * @param {MessageEvent} e  - The message event.
     */
    handleMessage(e) {
      const data = e.data;

      if (!data || typeof data !== 'object') {
        return;
      }

      if (data.type === this.BROWSER_MESSAGE_TYPE) {
        this.browserMessage(e);
        return;
      }

      if (
        e.origin === window.location.origin &&
        data.type === 'IntegrationReportHandler'
      ) {
        this.statusReceived(data.status, data.id, data.message, data.time);
      }
    },

    /**
     * Returns the settings of a browser check from drupalSettings.
     *
     * @param {string} key  - The check key.
     * @return {Object | null} The settings, or null for an unknown check.
     */
    browserSettings(key) {
      const settings =
        ((window.drupalSettings || {}).integrationReport || {}).browserChecks ||
        {};

      return Object.prototype.hasOwnProperty.call(settings, key)
        ? settings[key]
        : null;
    },

    /**
     * Returns the state of a browser check, created on first use.
     *
     * @param {string} key  - The check key.
     * @return {Object} The state.
     */
    browserState(key) {
      if (!this.browserStates.has(key)) {
        this.browserStates.set(key, {
          steps: [],
          ids: new Set(),
          serverCalls: 0,
          droppedFailure: false,
          finished: false,
          timer: null,
        });
      }

      return this.browserStates.get(key);
    },

    /**
     * Handle a message from the frame of a browser check.
     *
     * The check comes from the frame that sent the message, never from the
     * message.
     *
     * @param {MessageEvent} e  - The message event.
     */
    browserMessage(e) {
      // A frame without 'allow-same-origin' posts from the "null" origin.
      if (e.origin !== 'null' || !e.source) {
        return;
      }

      const frame = Array.from(
        document.querySelectorAll('iframe[data-browser-check]'),
      ).find((el) => el.contentWindow === e.source);

      if (!frame) {
        return;
      }

      const key = frame.dataset.browserCheck;
      const settings = this.browserSettings(key);
      const state = this.browserState(key);

      if (!settings || state.finished) {
        return;
      }

      if (e.data.kind === 'step') {
        this.browserStep(state, e.data);
      } else if (e.data.kind === 'serverCall') {
        state.serverCalls += 1;

        if (state.serverCalls > this.BROWSER_MAX_SERVER_CALLS) {
          frame.contentWindow.postMessage(
            {
              type: this.BROWSER_MESSAGE_TYPE,
              kind: 'serverCallResult',
              requestId: e.data.requestId,
              ok: false,
              error: 'The check made too many server calls.',
            },
            '*',
          );
          return;
        }

        this.serverCall(frame, key, settings, e.data);
      } else if (e.data.kind === 'done') {
        this.browserDone(key, settings);
      }
    },

    /**
     * Record a step result of a browser check.
     *
     * @param {Object} state  - The state of the check.
     * @param {Object} data   - The step message.
     */
    browserStep(state, data) {
      const id = String(data.id);
      const status = ['pass', 'fail', 'skipped'].includes(data.status)
        ? data.status
        : 'fail';

      if (state.ids.has(id) || state.steps.length >= this.BROWSER_MAX_STEPS) {
        // A dropped step keeps no details, but its failure still fails the
        // check.
        state.droppedFailure = state.droppedFailure || status === 'fail';
        return;
      }

      const time = Number(data.time);

      state.ids.add(id);
      state.steps.push({
        label: String(data.label).slice(0, 200),
        status,
        message:
          data.message === undefined ? '' : String(data.message).slice(0, 1000),
        time: Number.isFinite(time) && time >= 0 ? Math.round(time) : 0,
      });
    },

    /**
     * Finish a browser check and show its result in its row.
     *
     * @param {string} key       - The check key.
     * @param {Object} settings  - The settings of the check.
     */
    browserDone(key, settings) {
      const state = this.browserState(key);

      if (state.finished) {
        return;
      }

      state.finished = true;
      clearTimeout(state.timer);

      if (state.steps.length === 0) {
        state.steps.push({
          label: 'Script',
          status: 'fail',
          message: 'The script reported no steps.',
          time: 0,
        });
      }

      if (state.droppedFailure) {
        state.steps.push({
          label: 'Script',
          status: 'fail',
          message:
            'A step failed after the step limit or with an ID that was already used.',
          time: 0,
        });
      }

      const labels = { pass: 'Passed', fail: 'Failed', skipped: 'Skipped' };
      const time = state.steps.reduce((sum, step) => sum + step.time, 0);
      let status = time >= Number(settings.slowAfter) ? 'slow' : 'pass';

      if (state.steps.some((step) => step.status === 'fail')) {
        status = 'fail';
      }

      const items = state.steps
        .map((step) => {
          const message =
            step.message === ''
              ? ''
              : `<div class="integration-report-step-message">${Drupal.checkPlain(step.message)}</div>`;

          return `<li class="integration-report-step integration-report-step-${step.status}"><span class="integration-report-step-status">${labels[step.status]}</span> <span class="integration-report-step-label">${Drupal.checkPlain(step.label)}</span> <span class="integration-report-step-time">(${step.time} ms)</span>${message}</li>`;
        })
        .join('');

      this.statusReceived(
        status,
        key,
        `<div class="item-list"><ul>${items}</ul></div>`,
        time,
      );
    },

    /**
     * Fail a browser check that sends no 'done' in time.
     *
     * @param {string} key  - The check key.
     */
    startBrowserTimer(key) {
      const state = this.browserState(key);

      state.timer = setTimeout(() => {
        if (state.finished) {
          return;
        }

        state.steps.push({
          label: 'Script',
          status: 'fail',
          message: `The check did not finish within ${this.BROWSER_TIMEOUT / 1000} seconds.`,
          time: 0,
        });

        const settings = this.browserSettings(key);

        if (settings) {
          this.browserDone(key, settings);
        }
      }, this.BROWSER_TIMEOUT);
    },

    /**
     * Forward a server call of a browser check to the site.
     *
     * Only the names that the check lists go to the site, unless its
     * integration handles any name. The answer goes back to the frame.
     *
     * @param {HTMLIFrameElement} frame     - The frame of the check.
     * @param {string}            key       - The check key.
     * @param {Object}            settings  - The settings of the check.
     * @param {Object}            data      - The server call message.
     * @return {Promise<void>} Resolves when the answer is posted.
     */
    async serverCall(frame, key, settings, data) {
      const name = String(data.name);
      const reply = (message) => {
        // The frame's origin is opaque, so no other target origin matches it.
        frame.contentWindow.postMessage(
          {
            type: this.BROWSER_MESSAGE_TYPE,
            kind: 'serverCallResult',
            requestId: data.requestId,
            ...message,
          },
          '*',
        );
      };

      const allowed =
        settings.anyServerCall === true ||
        (Array.isArray(settings.serverCalls) &&
          settings.serverCalls.includes(name));

      if (!allowed || !/^[a-z0-9_]+$/.test(name)) {
        reply({ ok: false, error: 'The check has no such server call.' });
        return;
      }

      const separator = key.lastIndexOf('/');
      const path = [
        'admin/reports/integrations',
        encodeURIComponent(key.slice(0, separator)),
        encodeURIComponent(key.slice(separator + 1)),
        'server-call',
        name,
      ].join('/');

      try {
        const response = await fetch(Drupal.url(path), {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': window.drupalSettings.integrationReport.csrfToken,
          },
          body: JSON.stringify(
            data.payload && typeof data.payload === 'object'
              ? data.payload
              : {},
          ),
        });
        const answer = await response.json();

        if (response.ok) {
          reply({ ok: true, result: answer });
        } else {
          reply({
            ok: false,
            error: String(answer.error || 'The server call failed.'),
          });
        }
      } catch {
        reply({ ok: false, error: 'The server call failed.' });
      }
    },
  };

  window.addEventListener(
    'message',
    function handleMessage(e) {
      Drupal.IntegrationReport.handleMessage(e);
    },
    false,
  );

  /**
   * Toggles, run buttons and browser check timers of the report page.
   */
  Drupal.behaviors.integrationReport = {
    attach(context) {
      once(
        'integration-report-toggle',
        '.integration-report-toggle',
        context,
      ).forEach(function addToggleHandler(button) {
        button.addEventListener('click', function toggleRegion() {
          Drupal.IntegrationReport.toggle(button);
        });
      });

      once('integration-report-rerun', '[data-rerun-check]', context).forEach(
        function addRerunHandler(button) {
          button.addEventListener('click', function rerunCheck() {
            Drupal.IntegrationReport.rerunCheck(button.dataset.rerunCheck);
          });
        },
      );

      once(
        'integration-report-rerun',
        '[data-rerun-integration]',
        context,
      ).forEach(function addRerunHandler(button) {
        button.addEventListener('click', function rerunIntegration() {
          Drupal.IntegrationReport.rerunIntegration(
            button.dataset.rerunIntegration,
          );
        });
      });

      once(
        'integration-report-browser',
        'iframe[data-browser-check]',
        context,
      ).forEach(function startTimer(frame) {
        Drupal.IntegrationReport.startBrowserTimer(frame.dataset.browserCheck);
      });

      once('integration-report-init', '[data-integration]', context).forEach(
        function initIntegration(group) {
          Drupal.IntegrationReport.initIntegration(group);
        },
      );
    },
  };
})();
