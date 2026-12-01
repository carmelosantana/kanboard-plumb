<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Audit;

use InvalidArgumentException;
use Kanboard\Plugin\Plumb\Support\Details;
use Kanboard\Plugin\Plumb\Support\Ip;
use Kanboard\Plugin\Plumb\Support\UserAgent;

final readonly class AuditEvent
{
    public function __construct(
        public string $stream,
        public string $event,
        public int $createdAt,
        public ?int $actorId,
        public ActorKind $actorKind,
        public Via $via,
        public ?string $subjectType,
        public ?string $subjectId,
        public ?int $projectId,
        public ?string $outcome,
        public ?string $correlationId,
        public ?string $ip,
        public ?string $uaFamily,
        public array $details,
    ) {
        if (preg_match('/^[a-z0-9_-]{1,32}$/D', $stream) !== 1) {
            throw new InvalidArgumentException('Invalid stream id');
        }
        if (strlen($event) > 100 || preg_match('/^[a-z0-9_-]+(?:\.[a-z0-9_-]+)+$/D', $event) !== 1) {
            throw new InvalidArgumentException('Invalid event name');
        }
        if (! str_starts_with($event, $stream . '.')) {
            throw new InvalidArgumentException('Event name must start with the stream id followed by a dot');
        }

        self::validatePattern('subjectType', $subjectType, '/^[a-z][a-z0-9_.-]{0,31}$/D');
        self::validateLength('subjectId', $subjectId, 128);
        self::validatePrintable('subjectId', $subjectId);
        self::validatePattern('outcome', $outcome, '/^[a-z][a-z0-9_-]{0,23}$/D');
        self::validatePattern('correlationId', $correlationId, '/^[A-Za-z0-9._:-]{1,64}$/D');

        if ($ip !== null && Ip::truncate(explode('/', $ip, 2)[0]) !== $ip) {
            throw new InvalidArgumentException('IP address must be truncated');
        }
        if ($uaFamily !== null && ! UserAgent::isFamily($uaFamily)) {
            throw new InvalidArgumentException('Invalid user agent family');
        }
    }

    /** @param list<string> $literals Configured secrets to redact, as in Details::encode(). */
    public function detailsJson(array $literals = []): string
    {
        return Details::encode($this->details, $literals);
    }

    private static function validatePattern(string $field, ?string $value, string $pattern): void
    {
        if ($value !== null && preg_match($pattern, $value) !== 1) {
            throw new InvalidArgumentException("$field has invalid characters or length");
        }
    }

    /** Rejects invalid UTF-8, C0/C1 controls, DEL, line and paragraph separators, and bidi controls. */
    private static function validatePrintable(string $field, ?string $value): void
    {
        if ($value !== null && preg_match('/[\x{0}-\x{1F}\x{7F}-\x{9F}\x{2028}\x{2029}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $value) !== 0) {
            throw new InvalidArgumentException("$field contains control characters or invalid UTF-8");
        }
    }

    private static function validateLength(string $field, ?string $value, int $limit): void
    {
        if ($value !== null && mb_strlen($value, 'UTF-8') > $limit) {
            throw new InvalidArgumentException("$field must be at most $limit characters");
        }
    }
}
