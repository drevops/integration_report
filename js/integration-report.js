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
    // A passing response that takes this many milliseconds or more stays in
    // the 'warning' state.
    FAILURE_THRESHOLD: 10000,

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

    /**
     * Update the status table with a status response.
     *
     * @param {boolean} passed     - Whether the status is a pass or fail.
     * @param {string}  className  - The name of the PHP class the status
     *                             response belongs to.
     * @param {string}  message    - The messages returned by the status
     *                             response class callback.
     * @param {number}  time       - The amount of milliseconds it took to
     *                             complete the callback.
     */
    statusReceived(passed, className, message, time) {
      const safeClassName = Drupal.checkPlain(String(className));
      const statusRow = document.querySelector(
        `[data-status-result="${safeClassName}"]`,
      );
      const statusDebug = document.querySelector(
        `[data-debug-result="${safeClassName}"]`,
      );
      let responseText = '';

      if (!statusRow) {
        return;
      }

      const messageEl = statusRow.querySelector('.status-report-message');
      if (messageEl) {
        messageEl.insertAdjacentHTML('beforeend', this.sanitizeHtml(message));
      }

      // A row can get a callback result and a script result. A failure from
      // either one keeps the row state and its result text.
      if (passed && statusRow.classList.contains('error')) {
        return;
      }

      statusRow.classList.add('status-report-complete');

      if (time < this.FAILURE_THRESHOLD && passed) {
        statusRow.classList.remove('warning');
        statusRow.classList.add('ok');
        if (statusDebug) {
          statusDebug.classList.remove('open');
        }
        responseText = 'OK';
      } else if (!passed) {
        statusRow.classList.remove('warning', 'ok');
        statusRow.classList.add('error');
        responseText = 'FAIL';
        statusRow.classList.add('open');
        if (statusDebug) {
          statusDebug.classList.add('open');
        }
      } else {
        statusRow.classList.remove('ok');
        statusRow.classList.add('warning');
      }

      responseText += ` (${Number(time)}ms)`;

      const responseEl = statusRow.querySelector('.status-report-response');
      if (responseEl) {
        responseEl.textContent = responseText;
      }

      const spinner = statusRow.querySelector('.ajax-progress');
      if (spinner) {
        spinner.remove();
      }
    },

    // Sandbox frames that already posted their result.
    reportedFrames: new WeakSet(),

    /**
     * Handle a postMessage on the report page.
     *
     * A callback result is accepted only from the page origin. A script result
     * is accepted only from a sandboxed report frame, and only once.
     *
     * @param {MessageEvent} e - The message event.
     */
    handleMessage(e) {
      const data = e.data;

      if (!data || typeof data !== 'object') {
        return;
      }

      if (data.type === 'IntegrationReportSandbox') {
        this.sandboxReceived(e);
        return;
      }

      if (
        e.origin === window.location.origin &&
        data.type === 'IntegrationReportHandler'
      ) {
        this.statusReceived(data.success, data.class, data.message, data.time);
      }
    },

    /**
     * Handle a result that a report script posts from its sandboxed frame.
     *
     * The report class comes from the frame that sent the message, so a
     * script can only post the result of its own report. Messages are plain
     * text.
     *
     * @param {MessageEvent} e - The message event.
     */
    sandboxReceived(e) {
      // A sandboxed frame without 'allow-same-origin' posts from the "null"
      // origin.
      if (e.origin !== 'null' || !e.source) {
        return;
      }

      const frame = Array.from(
        document.querySelectorAll('iframe[data-report-sandbox]'),
      ).find(function isSender(el) {
        return el.contentWindow === e.source;
      });

      if (!frame || this.reportedFrames.has(frame)) {
        return;
      }

      this.reportedFrames.add(frame);

      const messages = Array.isArray(e.data.messages) ? e.data.messages : [];
      const items = messages
        .map(function toItem(text) {
          return `<li>${Drupal.checkPlain(String(text))}</li>`;
        })
        .join('');
      const time = Number(e.data.time);

      this.statusReceived(
        e.data.success === true,
        frame.getAttribute('data-report-sandbox'),
        items ? `<div class="item-list"><ul>${items}</ul></div>` : '',
        Number.isFinite(time) && time >= 0 ? time : 0,
      );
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
   * User status behavior for opening and closing status messages.
   */
  Drupal.behaviors.integrationReport = {
    attach(context) {
      const elements = once(
        'integration-report-open',
        '[data-status-result]',
        context,
      );
      elements.forEach(function addClickHandler(el) {
        el.addEventListener('click', function toggleOpen() {
          this.classList.toggle('open');
        });
      });
    },
  };
})();
