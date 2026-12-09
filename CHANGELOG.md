# Changelog

All notable changes to **darvis/livewire-injection-stopper** are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.6.0] - 2026-12-09

### Added
- Injection log: with `database_log.enabled` (or `INJECTION_STOPPER_DATABASE_LOG=true`) every blocked request is written to the new `injection_log` table: reason, IP, User-Agent, method, URL and, for a silenced Livewire exception, its class and message. Off by default. The migration ships with the package and runs with `php artisan migrate`, also while the log is off; publish it with the `livewire-injection-stopper-migrations` tag. A failing insert never stops the block response; it is logged as `[LivewireInjectionStopper] Could not write the injection log: …`
- Entries older than `database_log.retention_days` (30) are removed by `model:prune`, which the package schedules daily while the log is enabled. The app only needs a running scheduler
- A local MCP server, `php artisan mcp:start injection-stopper`, with the read-only tools `summarize-blocked-requests` and `list-blocked-requests`, registered when `laravel/mcp` (Laravel 12.41+) is installed. Turn it off with `mcp.enabled`, rename it with `mcp.handle`
- The model `Darvis\LivewireInjectionStopper\Models\InjectionLog` and the manager methods `recordBlockedRequest()`, `logsToDatabase()`, `databaseLogRetentionDays()`, `mcpEnabled()` and `mcpHandle()`
- A regression test for [#1](https://github.com/ArvidDeJong/livewire-injection-stopper/issues/1): a silenced exception never reaches Laravel's default error log (and so not Sentry either). Up to 1.2.x the package only hooked `renderable()`, so the block response went out while Laravel still reported the exception; 1.3.0 fixed that with `dontReport()` and `reportable()`. The test runs in debug mode, because Livewire 4.4.8+ already keeps the locked-property exception out of the report outside it

## [1.5.0] - 2026-11-30

### Fixed
- **Behaviour change for apps with Laravel Sanctum: requests are now actually blocked.** Before, the middleware was not in the `web` group there, so nothing was blocked: no User-Agent or IP check, no payload inspection, and silenced exceptions were answered with a 500 instead of the block response (they did stay out of Sentry). The package pushed the middleware onto the router only, and Sanctum's provider, which boots later, rebuilt the router's groups from the HTTP kernel without it. Any package that changes the kernel's middleware while it boots had the same effect. The middleware now goes into the kernel's `web` group. Before upgrading, check that `blocked_user_agents` and `block_all_array_injections` suit the app (a top-level array property bound from the browser gets a 403 under the defaults). After upgrading: `php artisan route:list --path=livewire -vv` lists `BlockInjectionAttempts` under the update route. An app that added the middleware to `bootstrap/app.php` itself as a workaround gets it once; the line can stay or go
- Documentation: since Livewire 4.4.8, `CannotUpdateLockedPropertyException` is not reported outside debug mode by Livewire itself, also with `silence_locked_property_exceptions` set to false. The Payload injection page says so now, and the test for the disabled switch checks the reporting in debug mode, where Livewire leaves it alone

## [1.4.0] - 2026-11-30

### Added
- Two more Livewire exceptions that only a forged request produces now get the block response and stay out of Laravel's exception reporting (Sentry included): `MissingFileUploadsTraitException` (a scanner starting an upload on a component without `WithFileUploads`) and `DirectlyCallingLifecycleHooksNotAllowedException` (a lifecycle hook such as `mount` called as an action). Before, they were reported as errors with a 500 response. Turn this off with `silence_locked_property_exceptions` set to false, together with the existing silencing
- They are logged as `[LivewireInjectionStopper] Blocked forged Livewire call` and dispatch `RequestBlocked` with the new reason `forged_call` (`RequestBlocked::FORGED_CALL`). A log alert or listener on `locked_property` does not see them; add the new reason if you count blocked attempts
- `SilentExceptionHandler::reason()` returns the `RequestBlocked` reason for a silenced exception
- The Payload injection page lists the Livewire exceptions that are deliberately not silenced, and why: a corrupt snapshot (a page open during a deploy, Livewire already answers it with a 419), a missing method or property (typos in a view) and the Livewire 4 request limits

## [1.3.1] - 2026-09-21

### Added
- Documentation pages [Installation](https://arviddejong.github.io/livewire-injection-stopper/installation.html) (with "Check that it works"), [Quick start](https://arviddejong.github.io/livewire-injection-stopper/quick-start.html) and [Troubleshooting](https://arviddejong.github.io/livewire-injection-stopper/troubleshooting.html) (symptom, cause, fix, with the literal log messages), and a complete feature test on the Testing page
- A docs guard test that checks every relative link and heading anchor, and that the home page links every page

### Fixed
Documentation only; the package itself is unchanged.
- The docs, the Boost files and `CLAUDE.md` said a nested key is never blocked. A name with a dot skips the `block_all_array_injections` rule, but it is still blocked when the whole name starts with a fixed prefix (`activeFilters.tags`, `hidden.0`). And `scalar_properties` is compared with the whole name, so `email` in the list does not cover `form.email`
- Not documented before: entries in `scalar_properties` must be lowercase. The property name is lowercased before the comparison and the entries are not, so `firstName` never matches
- The Security audit page said a file with public properties but without `use Livewire\Attributes\Locked` gets a warning. The command never prints that warning
- The Security audit page said `#[Locked] public bool $x = false;` on one line "is not recognised", which read as a false positive. Such a line is not seen at all. The limits now also name what else the scan skips: components that extend an own base class (the file must contain `extends Component`), properties without a default value, the types `float`, `array`, `?string`, `?int` and namespaced classes, and `#[Locked, Url]`
- The audit output examples left out the closing `Total:` and `📖 See https://livewire.laravel.com/docs/locked …` lines. Now also documented: `✅ No security issues found!` appears as well when `app/Livewire` does not exist, so it is not proof
- "The body is sent as plain text" is wrong: the block response has Laravel's default `Content-Type`, `text/html; charset=utf-8`
- The Testing page and the Boost skill said `Livewire::test()` never goes through the HTTP layer. It does, with all middleware disabled; the result is the same, and a component test therefore does not show that a top-level array update is blocked in the browser. The example no longer sends a CSRF token, because Laravel does not verify tokens while running tests
- "Livewire 4 rejects wrong-type values itself with a 419" only holds outside debug mode (checked against Livewire 4.4); in debug mode it rethrows the `TypeError`
- The Boost skill said the package hooks `renderable()`. Since 1.3.0 it hooks `dontReport()` and `reportable()` only; the block response comes from the middleware
- Not documented before: the middleware sits at the end of the `web` group, so a POST without a valid CSRF token gets Laravel's 419 before the package sees it; a request without a User-Agent is never blocked; `*` in `whitelist_routes` also matches slashes; a published list replaces the default list completely
- Removed claims the code cannot back: "Search engines are never blocked" (the default list holds none, a generic word you add blocks them), "which is most of them" about bots without a browser User-Agent, and "a bot that gets Not Found has no reason to try again"
- The FAQ named "price limits" among the audit's patterns; `price` is not one of them. The FAQ went from 11 to 10 questions
- The front matter description of the Security audit page and one FAQ question contained ` #[Locked]` unquoted, which YAML reads as a comment, so both were cut off at that point. They are quoted now
- Code examples that used `Cache` or `Log` without importing them

## [1.3.0] - 2026-09-18

**On 1.2.3? Update.** That version stopped the reporting of every exception in the application, so Sentry, Flare and the log received nothing at all. See Fixed.

Upgrading is `composer update darvis/livewire-injection-stopper`. The config keys, their defaults and the block response are unchanged, and a published config file keeps working. Only an application that extended `BlockInjectionAttempts` to override one of its protected methods has work to do; see Changed.

### Added
- Laravel 13 and Livewire 4 support. CI tests PHP 8.2 to 8.4 with Laravel 11, 12 and 13, on the lowest and the latest dependencies
- `RequestBlocked` event, dispatched for every blocked request and every silenced exception, with `reason`, `ip`, `userAgent`, `url` and `exception`. The reasons are `blocked_ip`, `blocked_user_agent`, `suspicious_payload` and `locked_property`
- `LivewireInjectionStopperManager::check()` runs the checks in order and returns the reason; `reject()` is the single rejection path that logs, dispatches the event and builds the response. Both are available through the `LivewireInjectionStopper` facade, as are the config accessors
- The Livewire update endpoint is recognised by its route name (ending in `livewire.update`, as in Livewire 3 and 4) as well as by the path `livewire/update`, so a custom Livewire update URI is inspected too
- Documentation site at [arviddejong.github.io/livewire-injection-stopper](https://arviddejong.github.io/livewire-injection-stopper/) with `llms.txt`, a Laravel Boost guideline and skill in `resources/boost/`, `SECURITY.md`, issue forms and a pull request template

### Changed
- `livewire/livewire` (3 or 4) is a runtime requirement instead of a dev dependency; the exception silencing always needed it
- PHP 8.2 is the minimum. PHP 8.1 was listed, but Laravel 11 already required 8.2
- `BlockInjectionAttempts` delegates every check to `LivewireInjectionStopperManager` and no longer has protected helper methods. An override of one of them in a subclass is no longer reached, silently. `LivewireInjectionStopperManager` is no longer `final` and is now the extension point: extend it and bind the subclass with `$this->app->singleton(LivewireInjectionStopperManager::class, MyManager::class)`. The middleware keeps its manager in a `protected` property
- The block response for a silenced exception is produced by the middleware instead of a `renderable()` callback; the response, the log line and the event are the same as before
- The log context of a blocked request now includes `reason`; the log messages are unchanged
- The config file moved from `src/config` to `config`. Publishing works as before
- The config keys are in alphabetical order. `response_status` and `response_message` have a comment block each. No key, default or behaviour changed
- Larastan runs at level 8, Pint uses the plain Laravel preset, and the tests no longer override the config defaults

### Fixed
- **Since 1.2.3, the package stopped the reporting of every exception in the application.** Its `reportable()` callback handled every `Throwable` and was registered with `->stop()`, which makes Laravel end the reporting after that callback for all exceptions, not only the silenced ones. Callbacks registered in `withExceptions()` (Sentry, Flare) and the log never received anything. The callback now only stops the two silenced exceptions
- On Livewire 4 the payload inspection never ran, because Livewire 4 serves its update endpoint at `/livewire-<hash>/update` and the middleware only knew the path `livewire/update`. The endpoint is now recognised by its route name
- On Livewire 4 outside debug mode, a locked-property attempt was answered by Livewire's own empty 419 instead of the block response, without a log line or event, because that exception renders itself before any `renderable()` callback runs. The middleware now replaces the rendered response, whoever rendered it
- `allowed_user_agents` was honoured by the facade but not by the middleware, so a whitelisted uptime monitor that matched a blocked pattern was still blocked
- The README and the docs listed `python-requests`, `curl`, `bot`, `spider` and `crawler` as default patterns; the actual defaults are `python`, `curl/` and named crawlers, and generic words are left out on purpose

## [1.2.3] - 2026-02-20
### Added
- Silent handling for Livewire bot-driven `TypeError` exceptions (for example: `Cannot assign array to property ...`) when they originate from Livewire update flows
- Payload update normalization for multiple Livewire request formats, improving detection of array-injection attempts

### Changed
- Exception silencing now integrates with `dontReport`, `reportable`, and `renderable` hooks for stronger compatibility with Laravel exception pipelines
- Improved local warning message text for blocked Livewire manipulation attempts
- Updated documentation to clarify Sentry/noise behavior, payload-injection handling, and custom `app/Exceptions/Handler.php` integration guidance

## [1.2.2] - 2026-01-05
### Changed
- Simplified `blocked_user_agents` config by using single `'python'` pattern instead of multiple variants
- Added documentation explaining that patterns use `str_contains()` for wildcard matching
- Removed redundant patterns: `python-requests`, `python/requests`, `python requests`, `python requests 2.`, `python-urllib` (all now covered by `'python'`)

## [1.2.1] - 2026-01-05
### Changed
- Added explicit pattern `'python requests 2.'` to blocked user agents for better detection of Python Requests 2.x versions

## [1.2.0] - 2026-01-04
### Added
- **Sentry Error Silencing** - Automatically silences `CannotUpdateLockedPropertyException` errors from being reported to Sentry and other error tracking services
- New `SilentExceptionHandler` class to handle locked property exceptions without reporting them
- New config option `silence_locked_property_exceptions` to enable/disable Sentry error silencing (enabled by default)
- Exception handling registration in ServiceProvider to catch and return 403 responses for locked property manipulation attempts

### Changed
- Updated README.md with new Sentry error silencing feature documentation
- ServiceProvider now registers exception handling for locked property exceptions

## [1.1.1] - 2026-01-03
### Added
- **Livewire Payload Injection Detection** - Detects and blocks attempts to inject arrays into scalar Livewire properties (type confusion attacks)
- **User-Agent Whitelist** - New `allowed_user_agents` config for monitoring tools (Sentry Uptime, UptimeRobot, Pingdom, StatusCake)
- **Block All Array Injections** - New `block_all_array_injections` config option to block arrays sent to top-level properties
- **Known Scalar Properties List** - New `scalar_properties` config with common property names that should never receive arrays
- New config option `check_payload_injection` to enable/disable payload checking

### Changed
- **Expanded blocked User-Agent list** - Added more HTTP clients and unwanted bots:
  - HTTP clients: `aiohttp`, `httpx`, `go-http-client`, `java/`, `okhttp`, `axios`, `node-fetch`, `libwww-perl`, `python-urllib`
  - SEO/AI bots: `ahrefsbot`, `semrushbot`, `dotbot`, `mj12bot`, `blexbot`, `dataforseo`, `bytespider`, `petalbot`, `gptbot`, `claudebot`, `ccbot`, `anthropic`
- Improved `curl` pattern matching (now `curl/` to be more specific)
- Improved `looksLikeScalarProperty()` method to also check exact property names and block arrays to non-nested properties
- Code style improvements (removed verbose PHPDoc blocks, consistent spacing)

## [1.0.0] - 2026-01-03
### Added
- **Spam Bot Blocking Middleware** - Automatically blocks automated spam bots (Python scripts, curl, wget, scrapy) from accessing your application
- **Livewire Security Audit Command** - `php artisan livewire-injection-stopper:audit` scans Livewire components for vulnerable public properties
- **IP Blocking** - Block specific IP addresses via configuration
- **User-Agent Blocking** - Block requests based on User-Agent patterns
- **Route Whitelisting** - Whitelist specific routes (e.g., webhooks) from bot blocking
- **Suspicious Payload Detection** - Detects and blocks suspicious Livewire update payloads
- **Configurable Settings** - Publish and customize all blocking rules via config file
- Support for PHP 8.1, 8.2, and 8.3
- Support for Laravel 11 and 12
- Support for Livewire 3

[Unreleased]: https://github.com/ArvidDeJong/livewire-injection-stopper/compare/v1.6.0...HEAD
[1.6.0]: https://github.com/ArvidDeJong/livewire-injection-stopper/compare/v1.5.0...v1.6.0
[1.5.0]: https://github.com/ArvidDeJong/livewire-injection-stopper/compare/v1.4.0...v1.5.0
[1.4.0]: https://github.com/ArvidDeJong/livewire-injection-stopper/compare/v1.3.1...v1.4.0
[1.3.1]: https://github.com/ArvidDeJong/livewire-injection-stopper/compare/v1.3.0...v1.3.1
[1.3.0]: https://github.com/ArvidDeJong/livewire-injection-stopper/compare/v1.2.3...v1.3.0
[1.2.3]: https://github.com/ArvidDeJong/livewire-injection-stopper/compare/v1.2.2...v1.2.3
[1.2.2]: https://github.com/ArvidDeJong/livewire-injection-stopper/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/ArvidDeJong/livewire-injection-stopper/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/ArvidDeJong/livewire-injection-stopper/compare/v1.1.1...v1.2.0
[1.1.1]: https://github.com/ArvidDeJong/livewire-injection-stopper/compare/v1.1.0...v1.1.1
[1.0.0]: https://github.com/ArvidDeJong/livewire-injection-stopper/releases/tag/v1.0.0
