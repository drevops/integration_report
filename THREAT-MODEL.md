# Threat model: Integration Report
<!-- threat-model-format: 1 -->

## System
- Integration Report (`drupal/integration_report`) is a Drupal module for Drupal 11.4 or newer and Drupal 12, on PHP 8.3 or newer. Site owners install it with Composer and grant the restricted `access integration report` permission to the roles that use its page.
- Developers of a site write report classes that extend `IntegrationReportBase` and tag them `integration_report`. The module lists them on `/admin/reports/integrations` and runs each report's `callback()` in an iframe that posts the result back to the page. The module makes no 3rd-party call itself and has no configuration, forms or database tables.
- The extension ships `src/`, `js/`, `css/`, the `*.yml` files, `integration_report.api.php` and the example module in `modules/integration_report_example`. `.gitattributes` keeps `tests/`, `scripts/`, `.github/` and the tooling configuration out of archives. `build/`, `vendor/` and `.logs/` are generated and git-ignored.
- Sites run on the public internet with the report page behind Drupal login, 1 site per installation (assumed). Drupal core supplies session authentication and sends `X-Frame-Options: SAMEORIGIN` on the report page (assumed: core behavior, not in this repository). The example module is for demonstration and is not enabled on production sites (assumed).
- Maintainers lint and test on GitHub Actions with the `drevops/eddy-tooling` package, and `deploy.yml` pushes branches and version tags to `DEPLOY_REMOTE`, the Drupal.org project repository (assumed: `RELEASING.md` gives it as the example; the value is a secret).

## Principals
- P1 3rd-party endpoint: a service that a report's `callback()` calls, or a network attacker on that path (the example reports call plain `http://example.com`). Controls: the status, headers and body of its responses, and any text a report copies from them into `messages`. Trusted for: nothing.
- P2 Other web origin: a page in another origin that a report viewer visits, or that holds a reference to the report page's window as its opener or frame. Controls: `MessageEvent` data sent to the report page, and cross-site requests that the viewer's browser sends to the module's routes. Trusted for: nothing.
- P3 Pull request author: anyone who opens a pull request against a `*.x` branch, from a fork or from a branch of this repository. Controls: every file in the pull request, including `tests/`, `.ahoy.yml` and `scripts/`, which `test.yml` runs on `pull_request`. Trusted for: nothing. A fork pull request runs with a read-only token and no secrets (assumed: GitHub default).
- P4 Authenticated user without the permission. Controls: requests to `/admin/reports/integrations` and `/admin/reports/integrations/{report_class}`. Trusted for: nothing on the module's routes.
- P5 Report viewer: a user with `access integration report`, which is `restrict access: TRUE` and which `README.md` says to grant only to trusted roles. Controls: the `{report_class}` path segment, and which callbacks run and when. Trusted for: seeing every report whose `access()` is TRUE and running its callback.
- P6 Upstream publisher: the publisher of `drevops/eddy-tooling`, the authors of the GitHub Actions in `.github/workflows/`, the Composer packages that the build resolves without a lock file, the npm packages in the tooling's `package-lock.json`, the `selenium/standalone-chromium` image and sqlite.org. Controls: the code that CI and deploy run. The `drevops/eddy-tooling` release that `~1.5.4` in `scripts/.eddy-tooling-version` allows supplies the PHPCS, PHPStan, Rector, Twig CS Fixer, ESLint, Stylelint, Jest and PHPUnit configuration and the npm `package.json` and lock file, since the project root commits none of them, and its `eddy-deploy` runs with the deploy SSH key. Trusted for: the content of the CI lint, test and deploy jobs; the `drevops/eddy-tooling` publisher is a trust root for all 3.
- P7 Report author: the developer who writes a report class (assumed: the site's own developers). Controls: `info()` (`name`, `description`, `js`, `use_callback`, `secure_callback`, `access`), the `callback()` result and `statusPage()` markup. Trusted for: script on the report page through the `js` URL, which loads a script of the author's choosing, and for the markup that `statusPage()` returns after `Xss::filterAdmin()` (I25).
- P8 Site administrator. Controls: which modules are enabled, which roles hold the permission, and the site's security settings. Trusted for: everything on the site.
- P9 Maintainer: a user with the maintain or admin role on the GitHub repository. Controls: pushes to `2.x`, version tags, repository secrets and variables, and approval of the `release` environment. Only these roles create a tag (assumed: the `tags` ruleset that `CONTRIBUTING.md` lists is applied). Trusted for: releasing code to the Drupal.org repository.

## Assets
- A1 Session of a report viewer: script that runs on `/admin/reports/integrations` acts with the viewer's permissions, which are often administrative (assumed).
- A2 Report results and the list of integrations: names, endpoints, messages and response times disclose a site's 3rd-party dependencies and their health.
- A3 Outbound calls of report callbacks: each callback run makes requests with the site's credentials and quota for that service (assumed: report classes hold API credentials).
- A4 Deploy credentials: `DEPLOY_SSH_KEY` pushes to the Drupal.org project repository, from which every site that installs the module gets its code.
- A5 Repository and CI integrity: the `GITHUB_TOKEN` of each job (`contents: write` in `draft-release-notes.yml`), `CODECOV_TOKEN`, the Actions caches and the version tags.

## Wanted
- W1 Script runs in a report viewer's browser from data that a 3rd-party endpoint or another origin controls: a callback result, a postMessage or the reflected `{report_class}`. Where: S1, S2, S3. Why: A1 is the most valuable asset the module touches. (assumed)
- W2 A user without `access integration report` sees a report or runs a callback, or a viewer runs the callback of a report whose `access()` or `use_callback` is FALSE. Where: S1. Why: it exposes A2 and spends A3. (assumed)
- W3 The `{report_class}` path segment makes the callback route serve, instantiate or reflect anything other than a registered report. Where: S1, S2. Why: the segment is the only request input. (assumed)
- W4 A pull request, a fork or a compromised upstream release reaches the deploy SSH key, a writable token or a cache that a push run restores. Where: S4, S5. Why: A4 and A5 reach every site that installs the module. (assumed)
- W5 Code reaches the Drupal.org repository without passing `Test`, a version tag deploys without the `release` environment or from outside the default branch, or a deploy rewinds a remote branch. Where: S5. Why: A4. (assumed)
- W6 A cross-site page makes a viewer's browser run a report callback or frame the report page. Where: S1. Why: A3. (assumed)

## Not wanted

## Validation
- V1 A finding names the principal that controls the input, the input, and each step from the entry point to the sink with file and symbol. (assumed)
- V2 A browser-side injection finding shows the payload executing or reaching the DOM of `/admin/reports/integrations` for a user who holds only `access integration report`, as `tests/src/FunctionalJavascript/IntegrationReportXssJsTest.php` does for postMessage payloads. (assumed)
- V3 A finding through the `js` URL shows how data from P1 or P2 reaches that URL, since P7 writes it. A finding through `statusPage()` output shows a payload that survives `Xss::filterAdmin()` (I25) and runs on the report page. (assumed)
- V4 A CI or deploy finding names the event that triggers the workflow, who can cause that event, the job's `permissions`, and the secret or token that the step reaches. (assumed)
- V5 Check route access and the reflected class name with `ahoy test-functional` (`tests/src/Functional/IntegrationReportTest.php`) and `ahoy test-unit` (`tests/src/Unit/Controller/IntegrationReportControllerTest.php`).
- V6 Check the message handler and the sanitizer with `ahoy test-javascript` (`js/integration-report.test.js`) and `ahoy test-functional-javascript`. Build the site first with `ahoy build`.
- V7 A cross-site or framing finding (W6) names the attacking page, the viewer's session that it relies on, and the callback request or framed report page that it reaches, with the cookie or header setting that lets the request through. (assumed)

## Surfaces
### S1 Report routes
- paths: `integration_report.routing.yml`, `integration_report.permissions.yml`, `integration_report.links.menu.yml`, `src/Controller/**`
- reached by: P2, P4, P5
- input: the `{report_class}` path segment of `/admin/reports/integrations/{report_class}`, and the session cookie that the browser sends with any request to either route.
- invariants:
  - I1 `jsCallback()` looks the report up by exact, case-sensitive short class name among the tagged reports, and never instantiates a class from `{report_class}`. Enforced: `src/IntegrationReportManager.php` `findReport()`.
  - I2 The 400 response for an unknown report escapes `{report_class}` with `Html::escape()`. Enforced: `src/Controller/IntegrationReportController.php` `jsCallback()`.
  - I3 `jsCallback()` throws a 403 for a report whose `access()` is FALSE and a 404 for one whose `isUseCallback()` is FALSE, before `menuCallback()` runs. Enforced: `src/Controller/IntegrationReportController.php` `jsCallback()`.
  - I4 `overview()` skips a report whose `access()` is FALSE, and inserts the name, description, class name and iframe URL through `@` placeholders of `FormattableMarkup`. Enforced: `src/Controller/IntegrationReportController.php` `overview()`.
  - I5 Callback responses send `Cache-Control: no-cache`, `Pragma: no-cache` and `Expires: -1`. Enforced: `src/Controller/IntegrationReportController.php` `jsCallback()`.
- sinks: `menuCallback()`, which runs report code and its outbound calls; the body of the 400 response; the `#suffix` markup of the overview table.

### S2 Report API and callback result
- paths: `src/IntegrationReport*.php`, `integration_report.services.yml`, `integration_report.api.php`, `modules/integration_report_example/**`
- reached by: P1, P7
- input: the `callback()` result (`success`, `messages`), whose messages can carry text from P1's responses; the `info()` settings, `statusPage()` markup and `js` URL from P7.
- invariants:
  - I6 `menuCallback()` renders `messages` through the `item_list` theme, so Twig escapes a plain string message; a `Markup` object or render array passes as markup. Enforced: `src/IntegrationReportBase.php` `menuCallback()`.
  - I7 `menuCallback()` encodes the result with `Json::encode()`, which hex-escapes `<`, `>`, `&`, `'` and `"`, so the result can't close the inline `<script>`. Enforced: `src/IntegrationReportBase.php` `menuCallback()`.
  - I8 The callback page posts the result with the target origin `window.location.origin`. Enforced: `src/IntegrationReportBase.php` `menuCallback()`.
  - I9 The report manager collects only services tagged `integration_report` that implement `IntegrationReportInterface`. Enforced: `integration_report.services.yml` `service_collector`, `src/IntegrationReportManager.php` `addReport()`.
  - I10 The example reports put only their fixed URL into `messages`, never response text. Enforced: `modules/integration_report_example/src/IntegrationReportExample1.php` `callback()`, `modules/integration_report_example/src/IntegrationReportExample2.php` `callback()`.
  - I25 `overview()` passes `statusPage()` output through `Xss::filterAdmin()` before it goes into the `#suffix`. The filter removes script, style and iframe elements, `on*` and `style` attributes and `javascript:` URLs. The `js` script tag and the callback iframe, which `overview()` builds itself, stay outside the filter. `overview()` marks the whole suffix safe once with `Markup::create()`, so the renderer doesn't filter it again, and every part must be escaped or filtered before it is appended. Enforced: `src/Controller/IntegrationReportController.php` `overview()`.
- sinks: the inline `<script>` of the callback page; `statusPage()` output in the overview `#suffix`, after `Xss::filterAdmin()` (I25); the `js` `<script src>` in the overview `#suffix`, whose attribute Drupal escapes through `#attributes` but whose URL loads any script that P7 names.

### S3 Report page script
- paths: `js/integration-report.js`, `integration_report.libraries.yml`, `css/**`
- reached by: P1 through the callback result, P2
- input: the `origin` and `data` (`type`, `success`, `class`, `message`, `time`) of each `message` event on the report page.
- invariants:
  - I11 `handleMessage` ignores a message whose `origin` is not `window.location.origin` or whose `type` is not `IntegrationReportHandler`. Enforced: `js/integration-report.js` `handleMessage`.
  - I12 `message` passes `sanitizeHtml()` before `insertAdjacentHTML()`: it parses in an inert document, keeps only `ALLOWED_TAGS` and `ALLOWED_ATTRS`, drops `script`, `style`, `iframe`, `object`, `embed` and form elements with their content, and removes an `href` whose URL-parsed scheme is `data:`, `javascript:` or `vbscript:`. Enforced: `js/integration-report.js` `Drupal.IntegrationReport.sanitizeHtml`.
  - I13 `className` passes `Drupal.checkPlain()` before it goes into a selector, and `time` is coerced with `Number()` and written with `textContent`. Enforced: `js/integration-report.js` `Drupal.IntegrationReport.statusReceived`.
- sinks: `insertAdjacentHTML()`, `querySelector()`.

### S4 CI build, lint and test
- paths: `.github/workflows/test.yml`, `.github/workflows/audit.yml`, `.github/workflows/assign-author.yml`, `.github/workflows/draft-release-notes.yml`, `.github/release-drafter.yml`, `scripts/eddy-tooling`, `scripts/.eddy-tooling-version`, `.ahoy.yml`, `renovate.json`, `tests/**`, `js/*.test.js`
- reached by: P3, P6, P9
- input: pull request code that `test.yml` assembles, lints and tests on `pull_request`, and that the `audit.yml` `security` job scans; the `drevops/eddy-tooling` release, with its tool configuration, `package.json` and `package-lock.json`; Composer packages resolved without a lock file; patches for the tooling in `composer.dev.json` `extra.patches` (none committed); the `p/php` Semgrep ruleset, fetched from the Semgrep registry on each run and not pinned; image updates that the Renovate `custom.regex` manager finds in `docker run <image>:<tag>@sha256:<digest>` lines of `.github/workflows/*.yml`.
- invariants:
  - I14 `scripts/eddy-tooling` installs `drevops/eddy-tooling` from the constraint in `scripts/.eddy-tooling-version` (`~1.5.4`). When the file is missing or empty it installs the newest stable release (`*`), so the committed file is the pin for what CI and deploy install. Enforced: `scripts/eddy-tooling` `manifest()`, `pin()`.
  - I15 The `lint` and `test` jobs get `contents: read` and nothing else. Enforced: `.github/workflows/test.yml` `jobs.lint.permissions`, `jobs.test.permissions`.
  - I16 The npm cache is on only for `push` runs, so a pull request run neither restores nor saves it. Enforced: `.github/workflows/test.yml` `Setup Node.js` `cache`.
  - I17 The sqlite source tarball is checked against a fixed SHA-256 before it builds. Enforced: `.github/workflows/test.yml` `Upgrade sqlite3`.
  - I18 The tooling installs npm packages with `npm ci --ignore-scripts`, and its own `.npmrc` sets `ignore-scripts=true`. Enforced: `vendor/drevops/eddy-tooling/src/eddy-assemble`, `vendor/drevops/eddy-tooling/assets/.npmrc` (the installed package, not committed).
  - I19 `assign-author.yml` runs only for pull requests from this repository, and skips pull requests that `renovate[bot]` opens, so an unreviewed digest bump of its action never runs with `pull-requests: write`. Enforced: `.github/workflows/assign-author.yml` `jobs.assign-author.if`.
  - I26 `scripts/eddy-tooling` stops before Composer runs when `composer.dev.json` declares a remote patch for `drevops/eddy-tooling` without a 64-character lowercase hex `sha256` key. A `file://` patch counts as local and needs no key. The download check itself is done by composer-patches 2.x (assumed: not read). Enforced: `scripts/eddy-tooling` `manifest()`.
  - I27 Renovate opens no pull request for a major update, and updates to the actions of `deploy.yml` and `draft-release-notes.yml` go on their own branch with automerge off, because no pull request check runs those workflows. Updates to the actions and the Semgrep image of `audit.yml` go on a separate branch with automerge off, because its `audit` job never runs on a pull request. Other updates still automerge. Enforced: `renovate.json` `packageRules`.
  - I29 The `audit` job (Scorecard) runs only on the schedule, `branch_protection_rule` and a push to the default branch, never on a pull request, and is the only job with `id-token: write`. The `security` job (CodeQL with `build-mode: none`, then Semgrep from an image pinned by digest) runs on pull requests, including forks, with `contents: read`, `actions: read` and `security-events: write`. Both checkouts set `persist-credentials: false`, and the Semgrep `docker run` gets no token. Enforced: `.github/workflows/audit.yml` `jobs.audit.if`, `jobs.*.permissions`.
- sinks: `run:` steps and `vendor/bin/*` commands, `actions/cache`, the Codecov upload with `CODECOV_TOKEN`, release-drafter with `contents: write`, the SARIF uploads to code scanning with `security-events: write`, and the Scorecard publish with `id-token: write`.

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
  - I28 A run of the default branch, or of the branch that `DEPLOY_BRANCH` names, fails before the push when `DEPLOY_BRANCH` names an existing branch other than the default branch, so 2 branches never force-push to 1 destination branch. The checkout ref is the job-level `HEAD_SHA`. Enforced: `.github/workflows/deploy.yml` `Deploy to Remote`, `jobs.deploy.env.HEAD_SHA`.
- sinks: `git push --force` to `DEPLOY_REMOTE` with `DEPLOY_SSH_KEY`.

## Global invariants
- G1 Every route of the module requires `access integration report`, which is `restrict access: TRUE`. Enforced: `integration_report.routing.yml` `requirements._permission`, `integration_report.permissions.yml`.
- G2 Data from a report result reaches the report page DOM only through `sanitizeHtml()` or `textContent`. Enforced: `js/integration-report.js` `Drupal.IntegrationReport.statusReceived`.
- G3 Every workflow starts from `permissions: {}` and grants each job only what it needs, and every checkout uses `persist-credentials: false`. Enforced: `.github/workflows/*.yml` `permissions`, `actions/checkout`.
- G4 Every 3rd-party action is pinned to a commit SHA and the Selenium image to a digest, and Renovate updates them after a release is 3 days old. Enforced: `.github/workflows/*.yml` `uses`, `renovate.json` `pinDigests`, `minimumReleaseAge`.
- G5 `git archive` output leaves out `tests/`, `scripts/`, `.github/`, the root `LICENSE` and the tooling configuration. Enforced: `.gitattributes` `export-ignore`.
