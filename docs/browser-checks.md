# Write a browser check

A browser check tests something that only works in a browser, such as a vendor's JavaScript SDK or a checkout widget. Read this page to add a browser check, write its script and keep its secrets on the server. It's for developers who know the parts of a report from [How Integration Report works](concepts.md).

A browser check's script runs in a sandboxed `<iframe>` on the report page, where it can't read the page or your site's responses as the person viewing the report. A browser check runs only live, because it needs a browser.

## Add a browser check

To add a browser check, call `browser()` with the URL of your script instead of adding steps:

```php
$integration->check('checkout', $this->t('Checkout in the browser'))
  ->browser(Url::fromUri('base:' . $this->moduleList->getPath('my_module') . '/js/checkout-check.js')->toString())
  ->data(new CheckoutData($this->config->get('public_key')))
  ->serverCall('verify', $this->verifyToken(...));
```

The check's PHP sets up the script with the following builder methods:

| Method | Description |
|---|---|
| `browser($script)` | The URL of the script: an `http` or `https` URL, or a path that starts with `/`. A check with a script has no server steps. |
| `page($page)` | What the frame loads before the script, rendered for an anonymous visitor. `BrowserPage::Minimal`, the default, loads Drupal core's JavaScript and the anonymous `drupalSettings`. `BrowserPage::Anonymous` loads the full frontend page that an anonymous visitor gets, with the theme, blocks and site-wide scripts. |
| `data($data)` | A `JsonSerializable` object whose JSON becomes `IntegrationReport.data`. Put only values the script may see, such as a public key. |
| `serverCall($name, $handler)` | A server call the script can make. The handler takes a `ServerCallRequest` and returns a `ServerCallResponse`. |

## Write the script

The script reports its steps through the `IntegrationReport` object:

```js
(async ({ IntegrationReport }) => {
  const token = await IntegrationReport.step('token', 'Test token created', () =>
    Vendor.createToken(IntegrationReport.data.publicKey),
  );

  await IntegrationReport.step('verify', 'Site verifies the token', async () => {
    const answer = await IntegrationReport.serverCall('verify', { token });
    if (!answer.valid) {
      throw new Error('The site rejected the token.');
    }
  });

  IntegrationReport.done();
})(window);
```

`IntegrationReport` has the following members:

| Member | Description |
|---|---|
| `data` | The values from `data()`, as a plain object. |
| `step(id, label, callback)` | Runs the callback and reports a step. The step passes when the callback returns or resolves, and fails with the error message when it throws or rejects. After a failure, later steps report **Skipped** without running. Returns the callback's value. |
| `serverCall(name, payload)` | Asks the site to run a server call of the check, and resolves with its answer. Rejects with the error when the call fails. |
| `done()` | Reports that the check has finished. Call it after the last step. |

A check that doesn't call `done()` within 30 seconds fails, and so does a script that throws an error outside a step or fails to load. Step messages show as plain text.

The example module's `ExampleBrowserIntegration` and its `js/example-browser-check.js` script form a working browser check that sends a value to the site and checks the answer.

## Handle server calls

A server call handler runs as normal PHP code in a request of the person viewing the report, so it can use secrets, such as a vendor's secret key:

```php
protected function verifyToken(ServerCallRequest $request): ServerCallResponse {
  $token = $request->getString('token');

  return ServerCallResponse::create(['valid' => $token !== NULL && $this->vendorClient->verify($token)]);
}
```

`ServerCallRequest` reads payload values with `getString()`, `getInt()`, `getBool()` and `has()`. For nested values, use `payload()`. The payload comes from the script, so validate each value. Everything in the `ServerCallResponse` reaches the script, so return results such as `valid`, never secrets. An exception in a handler goes to the site log, and the script gets a generic error.

The report page forwards only the server call names that the check lists. To take any name, implement `ServerCallHandlerInterface` on the integration: its `handleServerCall($check_id, $request)` method then receives every server call that no check lists.

## What the script can reach

A browser check's script runs in an `<iframe>` with `sandbox="allow-scripts"`, so the browser gives the script an opaque origin. The frame's page also sends a `Content-Security-Policy` with the same sandbox, so the page stays sandboxed when someone opens its URL directly.

The script can't read the report page, your site's cookies or its storage. It can't submit forms, open windows or navigate the report page. Drupal sets the session cookie with `SameSite=Lax` by default, so the browser leaves the cookie off the script's requests to your site. A site that sets `SameSite=None` lets the cookie go with a credentialed request, but CORS still keeps the script from reading your site's responses. The script sends `Origin: null`, so never answer it with both `Access-Control-Allow-Origin: null` and `Access-Control-Allow-Credentials: true`. The script can load scripts, styles and images from any host and call any host, so a vendor's SDK works as it does on a normal page.

The frame's page renders for an anonymous visitor. The site first checks that the person viewing the report may see the check. It then renders the page and its `drupalSettings` as the anonymous user.

The report page accepts a message only from the frame of its own check, and takes the check from that frame, never from the message. It forwards a server call only when the check lists its name, or when the integration implements `ServerCallHandlerInterface`. It sends the call with the viewer's session and a CSRF token. The site runs the handler only after it checks the permission, and the access of the integration and the check.
