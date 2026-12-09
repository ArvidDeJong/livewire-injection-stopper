---
title: "Injection log"
nav_order: 8
description: "Store every blocked request in the injection_log table, remove entries after a retention period, and read the log with an AI assistant through a local MCP server."
---

# Injection log

The package can write every request it blocks to a database table, `injection_log`. Entries older than the retention period are removed automatically, and a local MCP server lets an AI assistant (Claude Code, Cursor, any MCP client) read the log.

The log is off by default. Writing it means one insert per blocked request, which during a bot flood is exactly the load you don't want on a site that doesn't need the history.

## Turn it on

The migration ships with the package and runs with your other migrations, so the table exists whether the log is on or not.

```bash
php artisan migrate
```

Then enable the log in `.env`:

```dotenv
INJECTION_STOPPER_DATABASE_LOG=true
```

Or set `database_log.enabled` to `true` in the published config file. Run `php artisan config:cache` again if your app caches its config.

To change the migration, publish it first:

```bash
php artisan vendor:publish --tag=livewire-injection-stopper-migrations
```

## What is stored

Every blocked request becomes one row, written in the same place as the log line and the `RequestBlocked` event, so the three always agree.

| Column | Content |
| --- | --- |
| `reason` | `blocked_ip`, `blocked_user_agent`, `suspicious_payload`, `locked_property` or `forged_call` |
| `ip` | The client IP address, as `$request->ip()` returns it |
| `user_agent` | The User-Agent header, cut to 2000 characters |
| `method` | The HTTP method |
| `url` | The full URL with the query string, cut to 2000 characters |
| `exception` | The class of a silenced Livewire exception, otherwise empty |
| `message` | The message of that exception, otherwise empty |
| `created_at` | When the request was blocked |

The request body is not stored: it can hold the personal data a visitor typed into a form.

If the insert fails, for example because the migration has not run, the request is still blocked. The package writes `[LivewireInjectionStopper] Could not write the injection log: …` as a warning to the default log channel.

## Retention

Entries older than `database_log.retention_days` (30 by default) are removed by Laravel's `model:prune` command. While the log is enabled, the package adds that command to the scheduler itself, once a day at midnight, for the `InjectionLog` model only. Your app needs nothing but a running scheduler (`php artisan schedule:run` every minute). Check it with:

```bash
php artisan schedule:list
```

To prune by hand:

```bash
php artisan model:prune --model="Darvis\LivewireInjectionStopper\Models\InjectionLog"
```

## Read the log with an AI assistant

The package registers a local MCP server when [laravel/mcp](https://github.com/laravel/mcp) is installed. laravel/mcp needs Laravel 12.41 or newer, so it is not a requirement of this package.

```bash
composer require laravel/mcp
php artisan mcp:start injection-stopper
```

Add that second command to your MCP client as a stdio server, run from the root of the app. A local server reads the database of the machine it runs on: for the log of a production site, run it there over SSH.

The server has two tools. Both only read; nothing can be blocked, unblocked or deleted through them.

| Tool | Arguments | Answer |
| --- | --- | --- |
| `summarize-blocked-requests` | `days` (default 7) | The total, the count per reason, and the ten IP addresses and ten User-Agents that were blocked most often |
| `list-blocked-requests` | `days` (default 7), `reason`, `ip`, `limit` (default 50, at most 500) | The entries themselves, newest first |

Change the handle with `mcp.handle`, or leave the server out with `mcp.enabled` set to `false`.

## Read the log in code

`Darvis\LivewireInjectionStopper\Models\InjectionLog` is an ordinary Eloquent model, for a screen in your own admin:

```php
<?php

use Darvis\LivewireInjectionStopper\Models\InjectionLog;

$today = InjectionLog::query()
    ->where('created_at', '>=', now()->startOfDay())
    ->latest('id')
    ->get();
```
