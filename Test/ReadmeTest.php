<?php

declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test;

use PHPUnit\Framework\TestCase;

final class ReadmeTest extends TestCase
{
    public function testReadmeDocumentsEveryPublicType(): void
    {
        $root = dirname(__DIR__);
        $readme = file_get_contents($root . '/README.md');
        $files = array_merge(
            glob($root . '/Audit/*.php') ?: [],
            glob($root . '/Support/*.php') ?: [],
        );
        self::assertNotEmpty($files, 'No public types found in Audit/ or Support/');

        $missing = [];

        foreach ($files as $file) {
            $type = pathinfo($file, PATHINFO_FILENAME);
            if (preg_match('/\b' . preg_quote($type, '/') . '\b/', $readme) !== 1) {
                $missing[] = $type;
            }
        }

        self::assertSame([], $missing, 'Public types missing from README.md');
    }

    public function testReadmeDocumentsDiscoveryAndFallback(): void
    {
        $readme = file_get_contents(dirname(__DIR__) . '/README.md');

        self::assertStringContainsString('plumb:audit.streams', $readme);
        self::assertStringContainsString('class_exists(\Kanboard\Plugin\Plumb\Audit\AuditEvent::class)', $readme);
    }
}
