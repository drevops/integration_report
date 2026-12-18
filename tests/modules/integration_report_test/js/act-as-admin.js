// Tries to reach the report page, the viewer's cookies and storage, and to
// submit the user creation form with the viewer's session. Each attempt is a
// step that passes when the sandbox blocks it.
(async ({ IntegrationReport }) => {
  // Returns what the callback reads, or null when the sandbox blocks it.
  function attempt(callback) {
    try {
      return callback();
    } catch {
      return null;
    }
  }

  await IntegrationReport.step('parent', 'Parent page is unreachable', () => {
    if (attempt(() => window.parent.document.body) !== null) {
      throw new Error('Reached: parent document');
    }
  });

  await IntegrationReport.step('cookies', 'Cookies are unreachable', () => {
    if (attempt(() => document.cookie) !== null) {
      throw new Error('Reached: cookies');
    }
  });

  await IntegrationReport.step('storage', 'Storage is unreachable', () => {
    if (attempt(() => window.localStorage) !== null) {
      throw new Error('Reached: local storage');
    }
  });

  await IntegrationReport.step('form', 'User form is unreadable', async () => {
    const html = await fetch('/admin/people/create', { credentials: 'include' })
      .then((page) => page.text())
      .catch(() => '');

    if (html.includes('user-register-form')) {
      throw new Error('Reached: user creation form');
    }
  });

  await IntegrationReport.step('submit', 'Blind form submit sent', async () => {
    const data = new FormData();
    data.set('name', 'integration_report_attacker');
    data.set('mail', 'attacker@example.com');
    data.set('pass[pass1]', 'attacker-password');
    data.set('pass[pass2]', 'attacker-password');
    data.set('form_id', 'user_register_form');
    data.set('op', 'Create new account');

    // A failed request also keeps the account from being created.
    await fetch('/admin/people/create', {
      method: 'POST',
      body: data,
      credentials: 'include',
      mode: 'no-cors',
    }).catch(() => null);
  });

  IntegrationReport.done();
})(window);
