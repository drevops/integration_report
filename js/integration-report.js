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
     * @param {string}  reportId   - The plugin ID of the report the status
     *                             response belongs to.
     * @param {string}  message    - The messages returned by the report
     *                             callback.
     * @param {number}  time       - The amount of milliseconds it took to
     *                             complete the callback.
     */
    statusReceived(passed, reportId, message, time) {
      // Compare attribute values directly, so a plugin ID with selector or
      // HTML special characters still matches its row.
      const id = String(reportId);
      const statusRow = Array.from(
        document.querySelectorAll('[data-status-result]'),
      ).find((el) => el.dataset.statusResult === id);
      const statusDebug = Array.from(
        document.querySelectorAll('[data-debug-result]'),
      ).find((el) => el.dataset.debugResult === id);
      let responseText = '';

      if (!statusRow) {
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
        statusRow.classList.remove('warning');
        statusRow.classList.add('error');
        responseText = 'FAIL';
        statusRow.classList.add('open');
        if (statusDebug) {
          statusDebug.classList.add('open');
        }
      }

      responseText += ` (${Number(time)}ms)`;

      const responseEl = statusRow.querySelector('.status-report-response');
      if (responseEl) {
        responseEl.textContent = responseText;
      }

      const messageEl = statusRow.querySelector('.status-report-message');
      if (messageEl) {
        messageEl.insertAdjacentHTML('beforeend', this.sanitizeHtml(message));
      }

      const spinner = statusRow.querySelector('.ajax-progress');
      if (spinner) {
        spinner.remove();
      }
    },
  };

  /**
   * Respond to postMessages on the page.
   *
   * Fire statusReceived only for same-origin messages of the
   * 'IntegrationReportHandler' type.
   */
  window.addEventListener(
    'message',
    function handleMessage(e) {
      if (e.origin !== window.location.origin) {
        return;
      }
      if (e.data.type === 'IntegrationReportHandler') {
        Drupal.IntegrationReport.statusReceived(
          e.data.success,
          e.data.id,
          e.data.message,
          e.data.time,
        );
      }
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
