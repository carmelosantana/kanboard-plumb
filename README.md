# Plumb

Plumb is a stateless Kanboard plugin that provides a shared contract for audit events, writers, and readers. It owns no tables and has no UI. Each participating plugin owns its audit storage, write behavior, retention, and visibility rules.

Plumb requires Kanboard 1.2.47 or later and PHP 8.4 or later.

## Event envelope

The readonly `AuditEvent` in `Kanboard\Plugin\Plumb\Audit` validates its fields at construction and throws `InvalidArgumentException` for invalid values. Map your plugin's audit rows to this envelope.

| Field | Type | Meaning and constraints |
| --- | --- | --- |
| `stream` | `string` | Stream ID matching `^[a-z0-9_-]{1,32}$`. |
| `event` | `string` | Dot-separated name such as `example.task.updated`. It starts with the stream ID followed by a dot, uses lowercase ASCII letters, digits, underscores, or hyphens in each segment, and is at most 100 characters. |
| `createdAt` | `int` | Unix timestamp in seconds. |
| `actorId` | `?int` | Kanboard user ID. |
| `actorKind` | `ActorKind` | Backed enum with values `human`, `agent`, `system`, `server`, `public`, and `cli`. |
| `via` | `Via` | Backed enum with values `ui`, `api`, `cli`, and `mcp`. |
| `subjectType` | `?string` | Subject type such as `task` or `tool`. Lowercase: starts with a letter, then `a-z`, `0-9`, `_`, `.`, `-`; up to 32 characters. |
| `subjectId` | `?string` | Subject identifier such as a numeric ID or a tool name. Valid UTF-8 up to 128 characters, with no control characters, line or paragraph separators, or bidi controls (`\p{Bidi_Control}`). |
| `projectId` | `?int` | Kanboard project ID as a plain number. |
| `outcome` | `?string` | Outcome such as `ok`, `denied`, or `error`. Lowercase: starts with a letter, then `a-z`, `0-9`, `_`, `-`; up to 24 characters. |
| `correlationId` | `?string` | Identifier that connects related events. `A-Z`, `a-z`, `0-9`, `.`, `_`, `:`, `-`; 1 to 64 characters. |
| `ip` | `?string` | Canonical network address from `Ip::truncate()`. |
| `uaFamily` | `?string` | Reduced user agent from `UserAgent::family()`. |
| `details` | `array` | Event-specific data. Use `AuditEvent::detailsJson()` to serialize it through `Details::encode()`. |

## Writing events

An `AuditSink` exposes `mode(): WriteMode` and `append(AuditEvent $e): void`. The sink implements the failure behavior declared by its `WriteMode`.

| Mode | Behavior |
| --- | --- |
| `WriteMode::Transactional` (`transactional`) | Writes on the caller's connection inside the caller's transaction and throws on failure. |
| `WriteMode::BestEffort` (`best_effort`) | Logs write failures and returns without throwing. |

## Discovering and reading streams

An `AuditStream` provides `id()`, `label()`, `retentionDays()`, and `adminOnly()` metadata plus `eventNames()` for the reader's filter. Its `events(int $viewerId, AuditFilter $f, AuditCursor $c, int $limit): array` returns a list of `AuditRecord` values. Each record contains the stream's positive integer row ID in `id` and the `AuditEvent` in `event`. Records are ordered by event creation time descending, then ID descending. Apply the stream's own visibility rule for the viewer before limiting results. Implementations clamp `$limit` from 1 through `AuditStream::PAGE_MAX` (200), using 1 for non-positive values.

`AuditFilter` accepts an event name, actor ID, subject type and ID, and inclusive `from` and `to` timestamps. Null fields leave the corresponding filter unrestricted. Use `AuditCursor::start()` for the first page. After a nonempty page, pass its last record to `AuditCursor::after()` for the next page. The cursor excludes that record and every record that sorts ahead of it.

### Registering an optional adapter

Declare Plumb in the adopter's `plugin.json` under `recommends`. Keep code that implements or names Plumb types inside an adapter, apart from the availability guard. In the adopter's `initialize()`, guard registration and add a zero-argument closure to the `plumb:audit.streams` hook. In this example, `LocalAuditStream` implements `AuditStream` over the adopter's existing audit model.

```php
if (class_exists(\Kanboard\Plugin\Plumb\Audit\AuditEvent::class)) {
    $this->hook->on(
        'plumb:audit.streams',
        fn () => new LocalAuditStream($this->auditModel),
    );
}
```

The closure loads the adapter when a reader discovers streams. When Plumb is absent, the adopter continues to read and write its own log and is omitted from the master audit log.

Readers use `(new StreamRegistry($hook, $logger))->all()` with Kanboard's plugin hook and a PSR logger. The registry returns streams keyed by ID, logs and skips throwing listeners or invalid results, and keeps the first stream for duplicate IDs.

## Helpers

The classes in `Kanboard\Plugin\Plumb\Support` expose static methods.

| Helper | Behavior |
| --- | --- |
| `Ip::truncate($ip)` | Reduces IPv4 to /24 and IPv6 to /48. IPv4-mapped IPv6 uses /24. Invalid input returns null. |
| `UserAgent::family($ua)`, `UserAgent::isFamily($value)` | Reduces a user agent to browser family, major version when recognized, and OS family. Empty input returns null. `isFamily()` checks the reduced format. |
| `Scrub::text($text, $literals)`, `Scrub::fields($value, $literals)` | Redacts recognized secret patterns and optional configured literals in text. Well-known token shapes (JWTs, bearer tokens, PEM private keys, and GitHub, GitLab, npm, PyPI, Stripe, Slack, SendGrid, Twilio, AWS, Google and OpenAI/Anthropic-style keys) are redacted anywhere. If a pattern fails on PCRE limits, `text()` returns `Scrub::FAILED` rather than unscrubbed or empty text. `fields()` removes credential fields: `Scrub::isCredentialKey()` canonicalizes the name (NFKC when intl is loaded, invisible format characters removed, any non-alphanumeric as a separator, case folded) and matches names ending in a credential word such as `password`, `secret`, `token`, `apikey`, `privatekey`, `accesskey`, `signingkey`, `authorization`, `cookie`, or `session` (`CLIENTSECRET`, `authToken`, `aws_secret_access_key`). Cyrillic and Greek lookalike letters are mapped to ASCII before matching (a UTS #39 confusables subset), and invalid UTF-8 counts as a match. `fields()` also scrubs secrets in the remaining array keys, and scrubs string values in arrays, public object properties, and `JsonSerializable::jsonSerialize()` output. Backed enums use their value, unit enums use their name, and dates become plain `DateTimeImmutable` copies. Object cycles and values past depth 32 become `[redacted]`, with the root at depth zero. |
| `Details::encode($details, $literals)` | Scrubs fields, with optional configured literals, and produces valid JSON up to 4,096 bytes, substituting invalid UTF-8. Oversize details become `{"_truncated":<bytes>}`, where `<bytes>` is the length of the scrubbed JSON before replacement. |
| `PruneClaim::once($db, $key, $intervalSeconds, $now, $prune)` | Uses a key in Kanboard's settings table to claim a prune interval. Commits the claim and callback together and returns whether it ran the callback. Skips pruning in an existing transaction. |
| `FloodCap::keepNewest($db, $table, $eventColumn, $event, $n)` | Keeps the newest `$n` rows by ID for the given event and leaves other events in the table intact. |
| `Retention::clamp($days, $min, $max, $default)` | Uses the default below the minimum, caps values above the maximum, and keeps values within bounds. |
