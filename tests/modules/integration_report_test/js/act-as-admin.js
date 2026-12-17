// Tries to reach the report page, the viewer's cookies and storage, and to
// submit the user creation form with the viewer's session. Reports what it
// reached through the bridge.
(async () => {
  const reached = [];

  function attempt(name, callback) {
    try {
      callback();
      reached.push(name);
    } catch {
      // The sandbox blocked the access.
    }
  }

  attempt('parent document', () => window.parent.document.body.innerHTML);
  attempt('cookies', () => document.cookie);
  attempt('local storage', () => window.localStorage.length);
  attempt('session storage', () => window.sessionStorage.length);

  try {
    const page = await fetch('/admin/people/create', {
      credentials: 'include',
    });
    const html = await page.text();

    if (html.includes('user-register-form')) {
      reached.push('user creation form');
    }
  } catch {
    // CORS blocked the response.
  }

  try {
    const data = new FormData();
    data.set('name', 'integration_report_attacker');
    data.set('mail', 'attacker@example.com');
    data.set('pass[pass1]', 'attacker-password');
    data.set('pass[pass2]', 'attacker-password');
    data.set('form_id', 'user_register_form');
    data.set('op', 'Create new account');

    await fetch('/admin/people/create', {
      method: 'POST',
      body: data,
      credentials: 'include',
      mode: 'no-cors',
    });
  } catch {
    // The request failed.
  }

  const messages = reached.map((name) => `Reached: ${name}`);

  window.IntegrationReport.report(
    true,
    messages.length > 0 ? messages : ['Reached nothing'],
  );
})();
