# Write steps

A step is 1 test inside a check. Read this page to use the step classes that the module ships, check a TLS certificate and write steps of your own. It's for developers who know the parts of a report from [How Integration Report works](concepts.md).

## Shipped steps

A step is an object that implements `StepInterface`. Its `run()` method returns a `StepResult`, created with `StepResult::pass()`, `StepResult::fail()` or `StepResult::skipped()`, each with an optional message.

The module ships 3 step classes that each run a ready-made test:

| Class | Passes when |
|---|---|
| `HttpStatusStep` | The URL answers with the expected status code, `200` by default |
| `ResponseContainsStep` | The URL answers with a body that contains the given text, whatever the status code |
| `CertificateExpiryStep` | The host's TLS certificate is trusted, matches the host name and expires in the given number of days or later, `14` by default. It also takes the port, `443` by default |

The 2 HTTP steps extend `HttpStepBase` and send a `GET` request. To send another method, name the `method` argument, such as `method: 'HEAD'`. The steps fail with a message when the site can't connect to the URL. They stop reading a response body at 10 MB, measured after decompression. For a larger body, `ResponseContainsStep` fails. `HttpStatusStep` still checks the status, and its value for later steps is the response with an empty body.

Their messages show the URL without user info, and with `***` for each query string value.

## Write your own step

For a step of your own, pass a method to `CallbackStep`. The method receives a `StepContext`, which holds the HTTP client for the step's requests and the results of the earlier steps of the check. A step passes a value on with `StepResult::pass($message, $value)`, and a later step reads it with `$context->value('step_id')`:

```php
$integration->check('orders', $this->t('Orders'))
  ->step(new HttpStatusStep('list', $this->t('Order list answers'), 'https://api.example.com/orders'))
  ->step(new CallbackStep('count', $this->t('Order list is not empty'), $this->checkOrderCount(...)));
```

```php
protected function checkOrderCount(StepContext $context): StepResult {
  $body = $context->value('list')->getBody();

  if ($body->getSize() > 1000000) {
    return StepResult::fail($this->t('The order list is too large.'));
  }

  $orders = json_decode((string) $body, TRUE);

  return !is_array($orders) || $orders === [] ? StepResult::fail($this->t('The order list is empty or not valid.')) : StepResult::pass($this->t('@count orders.', ['@count' => count($orders)]));
}
```

`HttpStatusStep` passes on the response as its value, so the `count` step reads the response of the `list` step. The value of `ResponseContainsStep` is the body as a string. Check the size of a body before you decode it, because decoded JSON takes far more memory than its text.

The 10 MB limit covers only steps that extend `HttpStepBase`. For a request that your method sends through `$context->http()`, set your own limit.

For a step that several integrations reuse, extend `StepBase`. For a reusable step that checks 1 response, extend `HttpStepBase` and implement `evaluate()`.

When a step throws an exception, the step fails with a generic message. Exception text can hold credentials, so it goes only to the site log.

## Check a certificate

`CertificateExpiryStep` fails in 4 cases:

- The certificate expires within the given days.
- The certificate has already expired, even an untrusted one.
- The certificate doesn't chain to a trusted root or doesn't match the host name.
- The site can't connect or read the certificate.

Its messages name the host and port, and the expiry date when it matters. They leave out the text of connection errors.

`CertificateExpiryStep` runs only in the checks you add it to. In your integration's `define()`, pass it to `step()` as you would any other step. Its constructor takes the following arguments:

| Argument | Default | Description |
|---|---|---|
| `id` | Required | The step ID, unique within its check |
| `label` | Required | The step label on the report page |
| `host` | Required | The host whose certificate the step reads |
| `port` | `443` | The port of the TLS service |
| `days` | `14` | The step fails when the certificate expires within this many days. With `0`, a trusted certificate that matches the host fails only after it expires |
| `reader` | A `StreamCertificateReader` | Reads the certificate. See [Read the certificate another way](#read-the-certificate-another-way) |
| `time` | The system time | A `TimeInterface` that gives the current time, for tests |

Pass the optional arguments by name, so you can skip the ones that keep their default. To fail a check when the payments API's certificate has fewer than 30 days left:

```php
$integration->check('certificate', $this->t('API certificate'))
  ->step(new CertificateExpiryStep('expiry', $this->t('Certificate is valid for 30 days or more'), host: 'api.example.com', days: 30));
```

A failed step skips the steps after it in the same check. Give the certificate step a check of its own, as in this example, so the HTTP steps of your API check still run when the certificate is about to expire.

`CertificateExpiryStep` runs wherever its check runs: on the report page, and in scheduled runs when the settings include its check. To keep its TLS connections off page loads, run its check [only on the schedule](concepts.md#choose-when-a-check-runs). When its check starts failing in a scheduled run, the run sends a notification as it does for any other check. A passing result carries the expiry timestamp as its value, so a later step in the same check reads it with `$context->value('expiry')`.

The step opens its own TLS connection, so the step time limit of scheduled runs doesn't apply to it. Each connection can take up to 10 seconds. When the verified connection fails, `CertificateExpiryStep` connects a second time without verification to read the date of an expired certificate.

### Read the certificate another way

To read the certificate through a proxy or with a different time limit, pass your own reader as `reader`. A reader implements `CertificateReaderInterface`. Its `read($host, $port)` method returns a `Certificate` with the expiry timestamp and whether the certificate is trusted, or throws `CertificateReadException`. For a shorter time limit alone, pass the shipped reader with the seconds that each connection can take:

```php
new CertificateExpiryStep('expiry', $this->t('Certificate is valid'), host: 'api.example.com', reader: new StreamCertificateReader(5.0));
```

An integration plugin autowires its constructor, so it can take a reader service of your own and pass it to each step it adds.
