# Threat model: Integration Report
<!-- threat-model-format: 1 -->

## System
- Integration Report (`drupal/integration_report`) is a Drupal module for Drupal 11.5 or newer and Drupal 12, on PHP 8.3 or newer. Site owners install it with Composer and grant the restricted `access integration report` permission to the roles that use its page.
- Developers of a site write integration plugins: classes in the `Plugin\Integration` namespace of a module that extend `IntegrationBase` and carry the `#[Integration]` attribute. Each integration defines checks made of steps in `define()`. The module lists them on `/admin/reports/integrations` and runs each check in an iframe that posts the step results back to the page. The module makes no 3rd-party call itself and has no configuration, forms or database tables.
- The extension ships `src/`, `js/`, `css/`, the `*.yml` files, `integration_report.api.php` and the example module in `modules/integration_report_example`. `.gitattributes` keeps `tests/`, `scripts/`, `.github/` and the tooling configuration out of archives. `build/`, `vendor/` and `.logs/` are generated and git-ignored.
- Sites run on the public internet with the report page behind Drupal login, 1 site per installation (assumed). Drupal core supplies session authentication and sends `X-Frame-Options: SAMEORIGIN` on the report page (assumed: core behavior, not in this repository). The example module is for demonstration and is not enabled on production sites (assumed).
- Maintainers lint and test on GitHub Actions with the `drevops/eddy-tooling` package, and `deploy.yml` pushes branches and version tags to `DEPLOY_REMOTE`, the Drupal.org project repository (assumed: `RELEASING.md` gives it as the example; the value is a secret).

## Principals
- P1 3rd-party endpoint: a service that a step calls, or a network attacker on that path (the example integrations call plain `http://example.com`). Controls: the status, headers and body of its responses, and any text a step copies from them into its message. Trusted for: nothing.
- P2 Other web origin: a page in another origin that a report viewer visits, or that holds a reference to the report page's window as its opener or frame. Controls: `MessageEvent` data sent to the report page, and cross-site requests that the viewer's browser sends to the module's routes. Trusted for: nothing.
- P3 Pull request author: anyone who opens a pull request against a `*.x` branch, from a fork or from a branch of this repository. Controls: every file in the pull request, including `tests/`, `.ahoy.yml` and `scripts/`, which `test.yml` runs on `pull_request`. Trusted for: nothing. A fork pull request runs with a read-only token and no secrets (assumed: GitHub default).
- P4 Authenticated user without the permission. Controls: requests to `/admin/reports/integrations` and `/admin/reports/integrations/{integration}/{check}`. Trusted for: nothing on the module's routes.
- P5 Report viewer: a user with `access integration report`, which is `restrict access: TRUE` and which `README.md` says to grant only to trusted roles. Controls: the `{integration}` and `{check}` path segments, and which checks run and when. Trusted for: seeing every integration and check whose access is TRUE and running its checks.
- P6 Upstream publisher: the publisher of `drevops/eddy-tooling`, the authors of the GitHub Actions in `.github/workflows/`, the Composer packages that the build resolves without a lock file, the npm packages in the tooling's `package-lock.json`, the `selenium/standalone-chromium` image and sqlite.org. Controls: the code that CI and deploy run. The `drevops/eddy-tooling` release that `~1.5.0` in `scripts/.eddy-tooling-version` allows supplies the PHPCS, PHPStan, Rector, Twig CS Fixer, ESLint, Stylelint, Jest and PHPUnit configuration and the npm `package.json` and lock file, since the project root commits none of them, and its `eddy-deploy` runs with the deploy SSH key. Trusted for: the content of the CI lint, test and deploy jobs; the `drevops/eddy-tooling` publisher is a trust root for all 3.
- P7 Integration author: the developer who writes an integration plugin or implements `hook_integration_report_info_alter()` (assumed: the site's own developers). Controls: the attribute (`id`, `label`, `description`, `weight`, `https`, `libraries`, `deriver`), the `access()` and `getLibraries()` results, the checks and steps that `define()` adds, the step results and the `build()` render array. Trusted for: script on the report page through `libraries`, which load scripts of the author's choosing, and for the `build()` render array, whose `#markup` the renderer filters with `Xss::filterAdmin()` (I25).
- P8 Site administrator. Controls: which modules are enabled, which roles hold the permission, and the site's security settings. Trusted for: everything on the site.
- P9 Maintainer: a user with the maintain or admin role on the GitHub repository. Controls: pushes to `2.x`, version tags, repository secrets and variables, and approval of the `release` environment. Only these roles create a tag (assumed: the `tags` ruleset that `CONTRIBUTING.md` lists is applied). Trusted for: releasing code to the Drupal.org repository.

## Assets
- A1 Session of a report viewer: script that runs on `/admin/reports/integrations` acts with the viewer's permissions, which are often administrative (assumed).
- A2 Report results and the list of integrations: names, endpoints, messages and response times disclose a site's 3rd-party dependencies and their health.
- A3 Outbound calls of steps: each check run makes requests with the site's credentials and quota for that service (assumed: integration classes hold API credentials).
- A4 Deploy credentials: `DEPLOY_SSH_KEY` pushes to the Drupal.org project repository, from which every site that installs the module gets its code.
- A5 Repository and CI integrity: the `GITHUB_TOKEN` of each job (`contents: write` in `draft-release-notes.yml`), `CODECOV_TOKEN`, the Actions caches and the version tags.

## Wanted
- W1 Script runs in a report viewer's browser from data that a 3rd-party endpoint or another origin controls: a step result, a postMessage or a reflected path segment. Where: S1, S2, S3. Why: A1 is the most valuable asset the module touches. (assumed)
- W2 A user without `access integration report` sees an integration or runs a check, or a viewer runs a check of an integration or a check whose access is FALSE. Where: S1. Why: it exposes A2 and spends A3. (assumed)
- W3 The `{integration}` or `{check}` path segment makes the check route serve, instantiate or reflect anything other than a check of a discovered integration plugin. Where: S1, S2. Why: the segments are the only request input. (assumed)
- W4 A pull request, a fork or a compromised upstream release reaches the deploy SSH key, a writable token or a cache that a push run restores. Where: S4, S5. Why: A4 and A5 reach every site that installs the module. (assumed)
- W5 Code reaches the Drupal.org repository without passing `Test`, a version tag deploys without the `release` environment or from outside the default branch, or a deploy rewinds a remote branch. Where: S5. Why: A4. (assumed)
- W6 A cross-site page makes a viewer's browser run a check or frame the report page. Where: S1. Why: A3. (assumed)

## Not wanted

## Validation
- V1 A finding names the principal that controls the input, the input, and each step from the entry point to the sink with file and symbol. (assumed)
- V2 A browser-side injection finding shows the payload executing or reaching the DOM of `/admin/reports/integrations` for a user who holds only `access integration report`, as `tests/src/FunctionalJavascript/IntegrationReportXssJsTest.php` does for postMessage payloads. (assumed)
- V3 A finding through a report library shows how data from P1 or P2 reaches the library name or its script, since P7 writes both. A finding through the `build()` render array shows a payload that survives the renderer (I25) and runs on the report page. (assumed)
- V4 A CI or deploy finding names the event that triggers the workflow, who can cause that event, the job's `permissions`, and the secret or token that the step reaches. (assumed)
- V5 Check route access and the reflected integration ID with `ahoy test-functional` (`tests/src/Functional/IntegrationReportTest.php`) and `ahoy test-unit` (`tests/src/Unit/Controller/IntegrationReportControllerTest.php`), and plugin discovery and check runs with `ahoy test-kernel` (`tests/src/Kernel/IntegrationPluginManagerTest.php`).
- V6 Check the message handler and the sanitizer with `ahoy test-javascript` (`js/integration-report.test.js`) and `ahoy test-functional-javascript`. Build the site first with `ahoy build`.
- V7 A cross-site or framing finding (W6) names the attacking page, the viewer's session that it relies on, and the check request or framed report page that it reaches, with the cookie or header setting that lets the request through. (assumed)

## Surfaces
### S1 Report routes
- paths: `integration_report.routing.yml`, `integration_report.permissions.yml`, `integration_report.links.menu.yml`, `src/Controller/**`
- reached by: P2, P4, P5
- input: the `{integration}` and `{check}` path segments of `/admin/reports/integrations/{integration}/{check}`, and the session cookie that the browser sends with any request to either route.
- invariants:
  - I1 `runCheck()` looks the integration up by exact plugin ID among the discovered definitions, and instantiates only a defined plugin, never a class named by `{integration}`. It looks the check up by exact ID among the checks that the plugin's `define()` adds. Enforced: `src/IntegrationPluginManager.php` `getIntegration()`, `src/IntegrationBase.php` `getCheck()`.
  - I2 The 400 response for an unknown integration escapes `{integration}` with `Html::escape()`. Enforced: `src/Controller/IntegrationReportController.php` `runCheck()`.
  - I3 `runCheck()` throws a 403 for an integration whose `access()` is FALSE or a check whose access is FALSE, and a 404 for an unknown check, before any step runs. Enforced: `src/Controller/IntegrationReportController.php` `runCheck()`.
  - I4 `overview()` skips an integration whose `access()` is FALSE and a check whose access is FALSE. It inserts the labels and descriptions through `@` placeholders of `FormattableMarkup`, and the check key and the iframe URL, built with `Url::fromRoute()`, as render-array attributes that Drupal escapes. Enforced: `src/Controller/IntegrationReportController.php` `overview()`, `buildIntegrationRow()`, `buildCheckRow()`, `buildCheckFrame()`.
  - I5 Check responses send `Cache-Control: no-cache`, `Pragma: no-cache` and `Expires: -1`. Enforced: `src/Controller/IntegrationReportController.php` `runCheck()`.
- sinks: `buildCallbackPage()`, which runs report code and its outbound calls; the body of the 400 response; the overview render array.

### S2 Integration API and step results
- paths: `src/Integration*.php`, `src/Attribute/**`, `src/Builder/**`, `src/Definition/**`, `src/Step/**`, `src/Result/**`, `src/Runner/**`, `src/Controller/**`, `integration_report.services.yml`, `integration_report.api.php`, `modules/integration_report_example/**`
- reached by: P1, P7
- input: the step results (status and message), whose messages can carry text from P1's responses; the attribute settings, the checks and steps, the `build()` render array and the libraries from P7, after `hook_integration_report_info_alter()`.
- invariants:
  - I6 `buildCheckPage()` renders each step result through the `item_list` theme, and `buildStepItem()` inserts the message through an `@` placeholder, so a plain string message is escaped; a `Markup` object passes as markup. Enforced: `src/Controller/IntegrationReportController.php` `buildCheckPage()`, `buildStepItem()`.
  - I7 `buildCheckPage()` posts only `type`, `id`, `status` (a `ResultStatus` value), `message` and `time`, encoded with `Json::encode()`, which hex-escapes `<`, `>`, `&`, `'` and `"`, so the result can't close the inline `<script>`. Enforced: `src/Controller/IntegrationReportController.php` `buildCheckPage()`.
  - I8 The check page posts the result with the target origin `window.location.origin`. Enforced: `src/Controller/IntegrationReportController.php` `buildCheckPage()`.
  - I9 The plugin manager discovers only classes with the `Integration` attribute in the `Plugin\Integration` namespace of an enabled module, and instantiates only those that implement `IntegrationInterface`. Enforced: `src/IntegrationPluginManager.php` `__construct()`, core `ContainerFactory::createInstance()`.
  - I10 The example integrations put only their fixed URL and response headers into step messages, never response body text. Enforced: `modules/integration_report_example/src/Plugin/Integration/ExampleSiteIntegration.php` `define()`, `checkContentType()`, `modules/integration_report_example/src/Plugin/Integration/ExampleLibraryIntegration.php` `define()`, `src/Step/HttpStatusStep.php` `evaluate()`, `src/Step/ResponseContainsStep.php` `evaluate()`.
  - I25 `overview()` places each `build()` render array below the table without marking anything safe itself, so the renderer filters a plain-string `#markup` with `Xss::filterAdmin()`. The filter removes script, style and iframe elements, `on*` and `style` attributes and `javascript:` URLs. A `MarkupInterface` value, `#children` or an `inline_template` passes unfiltered, so P7 must keep P1 text out of them, as `README.md` says. Each check iframe is an `html_tag` element whose `src` Drupal escapes through `#attributes`. Enforced: `src/Controller/IntegrationReportController.php` `overview()`, `buildCheckFrame()`.
  - I26 An exception from a step goes to the log, and the step result carries a fixed message, so exception text never reaches the report page. A connection failure in an HTTP step reports the step's own URL, never the exception text. An exception from `define()` on the report page goes to the log, and the page shows a fixed message for that integration; on the check route it falls to core's exception handling. Enforced: `src/Runner/CheckRunner.php` `runStep()`, `src/Step/HttpStepBase.php` `run()`, `src/Controller/IntegrationReportController.php` `overview()`.
- sinks: the inline `<script>` of the check page; the `build()` render array below the table (I25); the integration libraries in `#attached`, which load any script that P7 names.

### S3 Report page script
- paths: `js/integration-report.js`, `integration_report.libraries.yml`, `css/**`
- reached by: P1 through the step results, P2
- input: the `origin` and `data` (`type`, `success`, `id`, `message`, `time`) of each `message` event on the report page.
- invariants:
  - I11 `handleMessage` ignores a message whose `origin` is not `window.location.origin` or whose `type` is not `IntegrationReportHandler`. Enforced: `js/integration-report.js` `handleMessage`.
  - I12 `message` passes `sanitizeHtml()` before `insertAdjacentHTML()`: it parses in an inert document, keeps only `ALLOWED_TAGS` and `ALLOWED_ATTRS`, drops `script`, `style`, `iframe`, `object`, `embed` and form elements with their content, and removes an `href` whose URL-parsed scheme is `data:`, `javascript:` or `vbscript:`. Enforced: `js/integration-report.js` `Drupal.IntegrationReport.sanitizeHtml`.
  - I13 `statusReceived()` finds the row and frame output by comparing `dataset` values with the check key, so the key never enters a selector. It treats any `status` other than `pass` or `slow` as a failure, and `time` is coerced with `Number()` and written with `textContent`. Enforced: `js/integration-report.js` `Drupal.IntegrationReport.statusReceived`.
- sinks: `insertAdjacentHTML()`, `querySelector()`.

### S4 CI build, lint and test
- paths: `.github/workflows/test.yml`, `.github/workflows/assign-author.yml`, `.github/workflows/draft-release-notes.yml`, `.github/release-drafter.yml`, `scripts/eddy-tooling`, `scripts/.eddy-tooling-version`, `.ahoy.yml`, `renovate.json`, `tests/**`, `js/*.test.js`
- reached by: P3, P6, P9
- input: pull request code that `test.yml` assembles, lints and tests on `pull_request`; the `drevops/eddy-tooling` release, with its tool configuration, `package.json` and `package-lock.json`; Composer packages resolved without a lock file; patches for the tooling in `composer.dev.json` `extra.patches` (none committed).
- invariants:
  - I14 `scripts/eddy-tooling` installs `drevops/eddy-tooling` from the constraint in `scripts/.eddy-tooling-version` (`~1.5.0`). When the file is missing or empty it installs the newest stable release (`*`), so the committed file is the pin for what CI and deploy install. Enforced: `scripts/eddy-tooling` `manifest()`, `pin()`.
  - I15 The `lint` and `test` jobs get `contents: read` and nothing else. Enforced: `.github/workflows/test.yml` `jobs.lint.permissions`, `jobs.test.permissions`.
  - I16 The npm cache is on only for `push` runs, so a pull request run neither restores nor saves it. Enforced: `.github/workflows/test.yml` `Setup Node.js` `cache`.
  - I17 The sqlite source tarball is checked against a fixed SHA-256 before it builds. Enforced: `.github/workflows/test.yml` `Upgrade sqlite3`.
  - I18 The tooling installs npm packages with `npm ci --ignore-scripts`, and its own `.npmrc` sets `ignore-scripts=true`. Enforced: `vendor/drevops/eddy-tooling/src/eddy-assemble`, `vendor/drevops/eddy-tooling/assets/.npmrc` (the installed package, not committed).
  - I19 `assign-author.yml` runs only for pull requests from this repository. Enforced: `.github/workflows/assign-author.yml` `jobs.assign-author.if`.
- sinks: `run:` steps and `vendor/bin/*` commands, `actions/cache`, the Codecov upload with `CODECOV_TOKEN`, release-drafter with `contents: write`.

### S5 Deploy and release
- paths: `.github/workflows/deploy.yml`, `scripts/eddy-tooling`, `scripts/.eddy-tooling-version`, `.gitattributes`, `RELEASING.md`
- reached by: P3 through the `if` gate only, P6, P9
- input: the `workflow_run` event of `Test` (`head_branch`, `head_sha`, `event`, `head_repository`); the branches and tags that P9 pushes; `eddy-deploy` from `drevops/eddy-tooling`; the `DEPLOY_*` secrets and variables.
- invariants:
  - I20 Deploy runs only when `Test` succeeded for a `push` event whose head repository is this repository. Enforced: `.github/workflows/deploy.yml` `jobs.deploy.if`.
  - I21 A version tag deploys through the `release` environment; the default branch and the `.x` branches without a `-` deploy through `canary`, which has no required reviewers. A `workflow_run` job always runs on the default branch, so the branch policy of both environments passes every tested ref. The `environment` expression and the I22 tag checks alone decide between `canary` and `release`. Enforced: `.github/workflows/deploy.yml` `jobs.deploy.environment`. The `release` environment has required reviewers (assumed: `CONTRIBUTING.md` lists it as a setting that maintainers turn on).
  - I22 A tag deploys only when `git tag --points-at` the tested commit lists it, it matches `^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?$`, and the commit is an ancestor of the default branch; only the tag is pushed. Enforced: `.github/workflows/deploy.yml` `Deploy to Remote`.
  - I23 A branch deploys only while the tested commit is still the branch tip, and runs of 1 branch deploy 1 at a time. Enforced: `.github/workflows/deploy.yml` `Deploy to Remote`, `jobs.deploy.concurrency`.
  - I24 The deploy job has `contents: read`, its checkout keeps no credentials, and the push checks pinned host keys with `StrictHostKeyChecking=yes`. Enforced: `.github/workflows/deploy.yml` `jobs.deploy.permissions`, `persist-credentials: false`; `vendor/drevops/eddy-tooling/src/eddy-deploy` (the installed package, not committed).
- sinks: `git push --force` to `DEPLOY_REMOTE` with `DEPLOY_SSH_KEY`.

## Global invariants
- G1 Every route of the module requires `access integration report`, which is `restrict access: TRUE`. Enforced: `integration_report.routing.yml` `requirements._permission`, `integration_report.permissions.yml`.
- G2 Data from a check result reaches the report page DOM only through `sanitizeHtml()` or `textContent`. Enforced: `js/integration-report.js` `Drupal.IntegrationReport.statusReceived`.
- G3 Every workflow starts from `permissions: {}` and grants each job only what it needs, and every checkout uses `persist-credentials: false`. Enforced: `.github/workflows/*.yml` `permissions`, `actions/checkout`.
- G4 Every 3rd-party action is pinned to a commit SHA and the Selenium image to a digest, and Renovate updates them after a release is 3 days old. Enforced: `.github/workflows/*.yml` `uses`, `renovate.json` `pinDigests`, `minimumReleaseAge`.
- G5 `git archive` output leaves out `tests/`, `scripts/`, `.github/` and the tooling configuration. Enforced: `.gitattributes` `export-ignore`.
