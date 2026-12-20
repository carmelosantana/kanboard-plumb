# Changelog

## 1.0.1 — 2026-12-20

- Run the test and release workflows on PHP 8.4, 8.5 and 8.6.
- No change to plugin behavior.

## 1.0.0 — 2026-12-01

- Add the Plumb plugin shell and manifest.
- Add the readonly `AuditEvent` envelope and the `ActorKind` and `Via` enums.
- Add `AuditSink` and `WriteMode` for transactional and best-effort writes.
- Add `AuditStream`, `AuditFilter`, `AuditCursor`, and `StreamRegistry` for reading and discovering streams via `plumb:audit.streams`.
- Add `Ip`, `UserAgent`, and `Scrub` for reducing audit metadata and redacting secrets.
- Scrub public object properties and `JsonSerializable` output, preserve enum values or names and dates, and mask object cycles and values past depth 32. Shared objects are scrubbed at each occurrence.
- Add `Details` for scrubbed JSON up to 4,096 bytes. Oversize details produce a valid `{"_truncated":<bytes>}` marker containing the byte length of the scrubbed JSON before replacement.
- Drop credential fields by canonical name, including concatenated, upper-case, Unicode-separated, invisible-character and Cyrillic or Greek lookalike spellings (`CLIENTSECRET`, `client‐secret`, `aws_secret_access_key`), redact well-known token shapes, and scrub secrets in array keys. PEM blocks are parsed without backtracking, and a PCRE failure yields `Scrub::FAILED`. Dates become plain `DateTimeImmutable` copies, so subclass properties are not encoded. `Details::encode()` and `AuditEvent::detailsJson()` accept configured literals.
- Reject control characters, line separators and bidi controls (`\p{Bidi_Control}`) in audit envelope fields; `subjectType`, `outcome` and `correlationId` use allowlists.
- `StreamRegistry` skips invalid stream IDs and logs a scrubbed, single-line exception message instead of the exception.
- Add `PruneClaim`, `FloodCap`, and `Retention` for log housekeeping.
