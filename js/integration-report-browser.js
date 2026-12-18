/**
 * @file
 * The IntegrationReport API in the frame of a browser check.
 *
 * The frame has an opaque origin. The API posts step results and server calls
 * to the report page, which accepts them only from this frame, and then loads
 * the check's script.
 */

((drupalSettings) => {
  const MESSAGE_TYPE = 'IntegrationReportBrowser';
  const SERVER_CALL_TIMEOUT = 30000;
  const settings = (drupalSettings.integrationReport || {}).browser || {};
  const pending = new Map();
  let lastRequestId = 0;
  let failed = false;
  let finished = false;

  function post(message) {
    // An opaque origin can't name the parent's origin. The frame-ancestors
    // policy of the frame page keeps the parent on the site.
    window.parent.postMessage({ type: MESSAGE_TYPE, ...message }, '*');
  }

  function errorMessage(error) {
    return error instanceof Error ? error.message : String(error);
  }

  function postStep(id, label, status, message, time) {
    post({
      kind: 'step',
      id: String(id),
      label: String(label),
      status,
      message,
      time,
    });
  }

  function failUnexpectedly(message) {
    if (finished) {
      return;
    }

    failed = true;
    postStep('script', 'Script', 'fail', message, 0);
    window.IntegrationReport.done();
  }

  window.addEventListener('message', (event) => {
    const data = event.data;

    if (
      event.source !== window.parent ||
      !data ||
      data.type !== MESSAGE_TYPE ||
      data.kind !== 'serverCallResult'
    ) {
      return;
    }

    const request = pending.get(data.requestId);

    if (!request) {
      return;
    }

    pending.delete(data.requestId);
    clearTimeout(request.timer);

    if (data.ok) {
      request.resolve(data.result);
    } else {
      request.reject(new Error(String(data.error)));
    }
  });

  window.IntegrationReport = {
    // The values from the check's data() in PHP.
    data: settings.data || {},

    /**
     * Runs 1 step and reports its result.
     *
     * After a step fails, later steps are reported as skipped without running.
     *
     * @param {string}   id        - The ID of the step, unique within the
     *                             check.
     * @param {string}   label     - The label of the step on the report page.
     * @param {Function} callback  - The step. It passes when it returns or
     *                             resolves, and fails with the error message
     *                             when it throws or rejects.
     * @return {Promise<any>} The value of the callback, or undefined when the
     *                        step failed or was skipped.
     */
    async step(id, label, callback) {
      if (finished) {
        return undefined;
      }

      if (failed) {
        postStep(
          id,
          label,
          'skipped',
          'Skipped because an earlier step failed.',
          0,
        );
        return undefined;
      }

      const start = performance.now();

      try {
        const value = await callback();
        postStep(id, label, 'pass', '', Math.round(performance.now() - start));
        return value;
      } catch (error) {
        failed = true;
        postStep(
          id,
          label,
          'fail',
          errorMessage(error),
          Math.round(performance.now() - start),
        );
        return undefined;
      }
    },

    /**
     * Asks the site to run a server call of the check.
     *
     * @param {string} name     - The name of the server call.
     * @param {Object} payload  - The values that the handler reads.
     * @return {Promise<Object>} The answer of the handler.
     */
    serverCall(name, payload = {}) {
      lastRequestId += 1;
      const requestId = lastRequestId;

      return new Promise((resolve, reject) => {
        const timer = setTimeout(() => {
          pending.delete(requestId);
          reject(new Error('The server call timed out.'));
        }, SERVER_CALL_TIMEOUT);

        pending.set(requestId, { resolve, reject, timer });

        try {
          post({ kind: 'serverCall', requestId, name: String(name), payload });
        } catch (error) {
          pending.delete(requestId);
          clearTimeout(timer);
          reject(error);
        }
      });
    },

    /**
     * Tells the report page that the check has reported all its steps.
     */
    done() {
      if (finished) {
        return;
      }

      finished = true;
      post({ kind: 'done' });
    },
  };

  window.addEventListener('error', () => {
    failUnexpectedly('The script threw an error.');
  });

  window.addEventListener('unhandledrejection', () => {
    failUnexpectedly('The script threw an error.');
  });

  if (typeof settings.script === 'string' && settings.script !== '') {
    const script = document.createElement('script');
    script.src = settings.script;
    script.addEventListener('error', () => {
      failUnexpectedly('The script could not be loaded.');
    });
    document.head.appendChild(script);
  }
})(drupalSettings);
