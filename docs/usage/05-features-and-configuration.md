# Features & Configuration

## Limit validation

To protect the report from massive queries, you can override `shouldValidateLimit()`:

```php
public function shouldValidateLimit(): bool
{
    return true; // validates against config('reports.limit')
}
```

When enabled, the package:

- Throws `EmptyReportException` (subclass of `ReportException`) if the result count is `0`
- Throws `ReportLimitExceededException` (subclass of `ReportException`) if the result count is greater than `config('reports.limit')`
- Applies consistently across `process()`, `stream()`, `download()`, and `output()`
- Respects `->limit(...)` clauses defined on the query builder without mutating the original builder

Configure the limit in `config/reports.php` (default: `1000`). Set it to `0` or `null` to disable the upper record limit while still rejecting empty datasets.

## Paper configuration

Customize the size and orientation:

```php
public function paper(): string|array
{
    return 'a4'; // or [0, 0, 500, 800]
}

public function orientation(): string
{
    return 'landscape';
}
```

## Custom PDF engines

DomPDF is the default renderer.

If you want to use a different engine (e.g. Snappy/Wkhtmltopdf), bind the renderer interface in your application container.

See: ../configuration.md

Next: [Security & robustness](06-security.md)
Back: [Controller integration](04-controller-integration.md)
