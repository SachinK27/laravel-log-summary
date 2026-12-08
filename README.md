# Laravel Log Summary

A lightweight Artisan command that parses, normalizes, and groups duplicate log entries from your Laravel log files directly in the terminal.

When debugging a production server over SSH, raw `laravel.log` files are often flooded with thousands of lines of repetitive stack traces. `php artisan log:summary` collapses duplicate errors into a clean, ranked CLI table—showing you what is failing most often, which file and line triggered it, and when it last happened.

## Features

- **Smart Error Grouping:** Automatically normalizes numeric IDs and UUIDs so recurring messages like `Order #104 failed` and `Order #105 failed` are grouped into a single row instead of cluttering the output.
- **Memory-Safe Streaming:** Reads files line-by-line using PHP's `SplFileObject`, allowing you to inspect multi-hundred-megabyte production logs without hitting memory limits.
- **Automatic Log Detection:** Works out of the box with both `single` (`storage/logs/laravel.log`) and `daily` (`storage/logs/laravel-YYYY-MM-DD.log`) log channels.
- **Exact Source Pinpointing:** Extracts the originating filename and line number directly from the exception message or the top frame of the stack trace.
- **Zero Heavy Dependencies:** Relies strictly on `illuminate/console` and `illuminate/support`.

## Requirements

- PHP `8.2` or higher
- Laravel `10.x`, `11.x`, `12.x`, or `13.x`

## Installation

Install the package via Composer:

```bash
composer require reskyu/laravel-log-summary
```

If you only plan to use the command in local or staging environments, install it as a dev dependency:

```bash
composer require --dev reskyu/laravel-log-summary
```

Laravel's package auto-discovery will automatically register `Reskyu\LogSummary\LogSummaryServiceProvider`. No config publishing or manual registration is required.

## How to Use

### Basic Summary

Run the command with no arguments to inspect your default `laravel.log` (or the most recently modified `.log` file in `storage/logs/`):

```bash
php artisan log:summary
```

### Command Options

| Option | Description | Default |
| :--- | :--- | :--- |
| `--level=` | Filter entries by PSR-3 log level (`debug`, `info`, `notice`, `warning`, `error`, `critical`, `alert`, `emergency`). Case-insensitive. | All levels |
| `--today` | Restrict results to log entries recorded on the current date (`YYYY-MM-DD`). | Off |
| `--limit=` | Maximum number of grouped rows to display, sorted by highest occurrence count first. | `15` |
| `--file=` | Path to a specific log file. Accepts paths relative to your Laravel base path or full absolute paths. | Latest in `storage/logs` |

---

### Practical Examples

**1. Check what broke in production today**
Filter out `info` and `debug` noise to see only today's errors:
```bash
php artisan log:summary --level=error --today
```

**2. Inspect a specific daily log file**
Target an older rotated log file from a specific date:
```bash
php artisan log:summary --file=storage/logs/laravel-2026-12-08.log
```

**3. Inspect a custom channel log (e.g., queue workers or payments)**
If you write background worker or webhook logs to a separate file:
```bash
php artisan log:summary --file=storage/logs/worker.log --limit=25
```

**4. Check critical failures only**
Quickly verify whether any `CRITICAL` or `ALERT` level exceptions occurred:
```bash
php artisan log:summary --level=critical
```

---

## How Grouping & Normalization Works

In real applications, the same bug often produces slightly different log messages depending on the record being processed. For example:

```text
[2026-12-08 10:12:01] production.ERROR: Invoice 4821 could not be generated for user 99 {"exception":"..."}
[2026-12-08 10:14:33] production.ERROR: Invoice 4825 could not be generated for user 104 {"exception":"..."}
[2026-12-08 10:19:10] production.ERROR: Invoice 4890 could not be generated for user 12 {"exception":"..."}
```

Before grouping entries, `LogParser` performs three steps:
1. **Strips trailing JSON context** (`{"userId":...,"exception":...}`) so stack trace payloads do not break message matching.
2. **Normalizes dynamic identifiers** by replacing UUIDs with `{uuid}` and standalone integers with `{id}` (`Invoice {id} could not be generated for user {id}`).
3. **Combines `Level + Normalized Message + File:Line`** into a unique key, incrementing the occurrence counter and tracking the most recent timestamp.

As a result, all three log entries above collapse into a single row with a count of `3`.

---

## Example Terminal Output

```text
Log file: laravel.log
+-------+----------+--------------------------------------------------------------+-------------------------+---------------------+
| Count | Level    | Message                                                      | Location                | Last Seen           |
+-------+----------+--------------------------------------------------------------+-------------------------+---------------------+
| 42    | ERROR    | SQLSTATE[23000]: Integrity constraint violation: 1062 Dup... | OrderController.php:84  | 2026-12-08 13:10:22 |
| 19    | ERROR    | Attempt to read property "email" on null                     | InvoiceService.php:112  | 2026-12-08 12:45:09 |
| 7     | WARNING  | Slow webhook response from payment gateway                   | WebhookHandler.php:39   | 2026-12-08 11:18:40 |
| 3     | CRITICAL | Connection refused [tcp://127.0.0.1:6379]                    | Connector.php:68        | 2026-12-08 09:02:14 |
+-------+----------+--------------------------------------------------------------+-------------------------+---------------------+
```

---

## Troubleshooting

- **`No log file found in storage/logs.`**
  Ensure your application has written at least one `.log` file to `storage/logs/`, or pass an explicit path using `--file=/path/to/your.log`.
- **`No matching log entries found.`**
  Your log file exists, but no entries matched your active `--level` or `--today` filters (or the file is empty). Run `php artisan log:summary` without flags to verify raw entries exist.
- **Location shows `-`**
  Standard `Log::info('Message')` or `Log::warning('Message')` calls do not include an exception stack trace, so no `.php` file or line number is present in the log entry.

## Contributing

Contributions and pull requests are welcome. If you find an edge case with custom Monolog formatters or multiline messages, feel free to open an issue or submit a PR.

## License

The MIT License (MIT). Please see [LICENSE.md](LICENSE.md) for details.