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

        self::validateLength('subjectType', $subjectType, 32);
        self::validateLength('subjectId', $subjectId, 128);
        self::validateLength('outcome', $outcome, 24);
        self::validateLength('correlationId', $correlationId, 64);

        if ($ip !== null && Ip::truncate(explode('/', $ip, 2)[0]) !== $ip) {
            throw new InvalidArgumentException('IP address must be truncated');
        }
        if ($uaFamily !== null && ! UserAgent::isFamily($uaFamily)) {
            throw new InvalidArgumentException('Invalid user agent family');
        }
    }

    public function detailsJson(): string
    {
        return Details::encode($this->details);
    }

    private static function validateLength(string $field, ?string $value, int $limit): void
    {
        if ($value !== null && mb_strlen($value, 'UTF-8') > $limit) {
            throw new InvalidArgumentException("$field must be at most $limit characters");
        }
    }
}
