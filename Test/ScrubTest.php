<?php
declare(strict_types=1);

namespace Kanboard\Plugin\Plumb\Test;

use Kanboard\Plugin\Plumb\Audit\Via;
use Kanboard\Plugin\Plumb\Support\Scrub;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class ScrubTest extends TestCase
{
    /** message, secrets that must be gone, text that must survive */
    public static function shapes(): array
    {
        return [
            'password=' => ['login failed password=hunter2 for ops', ['hunter2'], ['password=[redacted]', 'for ops']],
            'pass:' => ['pass: hunter2', ['hunter2'], ['pass=[redacted]']],
            'pwd=' => ['pwd=hunter2;', ['hunter2'], ['pwd=[redacted]']],
            'passwd' => ['passwd = hunter2', ['hunter2'], ['passwd=[redacted]']],
            'secret' => ['client secret: s3cr3t-value', ['s3cr3t-value'], ['secret=[redacted]']],
            'token' => ['token=tok_123', ['tok_123'], ['token=[redacted]']],
            'api_key' => ['api_key: sk-live-123', ['sk-live-123'], ['api_key=[redacted]']],
            'apikey prefixed' => ['smtp_api-key=sk-live-123', ['sk-live-123'], ['api-key=[redacted]']],
            'username' => ['username=ops@example.test rejected', ['ops@example.test'], ['username=[redacted]', 'rejected']],
            'user' => ['user: opsbot', ['opsbot'], ['user=[redacted]']],
            'double-quoted with spaces' => ['password="correct horse battery" bad', ['correct', 'horse', 'battery'], ['password=[redacted]', 'bad']],
            'single-quoted with spaces' => ["secret='two words' end", ['two', 'words'], ['secret=[redacted]', 'end']],
            'authorization bearer' => ["Authorization: Bearer abc.def\nnext line", ['Bearer', 'abc.def'], ['Authorization=[redacted]', 'next line']],
            'authorization basic' => ['authorization: Basic b3BzOmh1bnRlcjI=', ['Basic', 'b3BzOmh1bnRlcjI='], ['authorization=[redacted]']],
            'proxy-authorization' => ['Proxy-Authorization: Basic b3BzOmh1bnRlcjI=', ['b3BzOmh1bnRlcjI='], ['Proxy-Authorization=[redacted]']],
            'url userinfo' => ['cannot reach smtp://ops:hunter2@mail.example.test:587', ['ops:', 'hunter2'], ['smtp://[redacted]@mail.example.test:587']],
            'auth plain' => ['> AUTH PLAIN AG9wcwBodW50ZXIy', ['AG9wcwBodW50ZXIy'], ['AUTH PLAIN [redacted]']],
            'auth login 334 lines' => ["> AUTH LOGIN\n< 334 VXNlcm5hbWU6\n> b3Bz\n< 334 UGFzc3dvcmQ6\n> aHVudGVyMg==\n< 535 failed",
                ['b3Bz', 'aHVudGVyMg=='], ['AUTH LOGIN', '334 VXNlcm5hbWU6', '535 failed']],
            'json double-quoted' => ['{"password":"x y","user":"bob"}', ['x y', 'bob'], ['"password=[redacted]', '"user=[redacted]']],
            'json single-quoted' => ["{'token': 'abc def'}", ['abc', 'def'], ["'token=[redacted]"]],
            'json authorization' => ['{"Authorization":"Bearer abc.def"}', ['Bearer', 'abc.def'], ['"Authorization=[redacted]']],
            'escaped double quote' => ['{"password":"a\\"b c","user":"bob"}', ['a\\"b', 'b c', 'bob'], ['"password=[redacted]', '"user=[redacted]']],
            'escaped single quote' => ["{'token': 'a\\'b c'}", ["a\\'b", 'b c'], ["'token=[redacted]"]],
            'unterminated quote' => ["password: \"a b c\nnext", ['a b c', 'b c'], ['password=[redacted]', 'next']],
            'camelCase compound' => ['authToken=xyz123', ['xyz123'], ['authToken=[redacted]']],
            'PascalCase compound' => ['ClientSecret: xyz123', ['xyz123'], ['ClientSecret=[redacted]']],
            'snake compound' => ['access_token=tok_456', ['tok_456'], ['access_token=[redacted]']],
            'kebab compound' => ['x-api-key: k-789', ['k-789'], ['x-api-key=[redacted]']],
            'credentials' => ['credentials=ops:hunter2', ['ops:hunter2', 'hunter2'], ['credentials=[redacted]']],
            'credential' => ['credential: abc', ['abc'], ['credential=[redacted]']],
            'auth xoauth2' => ['AUTH XOAUTH2 dXNlcj1vcHMBYXV0aD1CZWFyZXIgeHl6AQE=', ['dXNlcj1vcHMBYXV0aD1CZWFyZXIgeHl6AQE='], ['AUTH XOAUTH2 [redacted]']],
        ];
    }

    /** @dataProvider shapes */
    #[DataProvider('shapes')]
    public function testShapes(string $message, array $gone, array $kept): void
    {
        $out = Scrub::text($message);
        foreach ($gone as $secret) {
            $this->assertStringNotContainsString($secret, $out, $out);
        }
        foreach ($kept as $text) {
            $this->assertStringContainsString($text, $out, $out);
        }
    }

    /** @return array<string,array{0:int,1:string,2:string}> size, value fill, quote */
    public static function longQuotedValues(): array
    {
        $rows = [];
        foreach (['10 KB' => 10 * 1024, '100 KB' => 100 * 1024, '1 MB' => 1024 * 1024] as $label => $size) {
            $rows[$label.' double'] = [$size, 'x', '"'];
            $rows[$label.' double escaped'] = [$size, 'x\\"', '"'];
            $rows[$label.' single'] = [$size, 'x', "'"];
            $rows[$label.' single escaped'] = [$size, "x\\'", "'"];
        }
        return $rows;
    }

    /**
     * A long quoted value must not exhaust PCRE (which would turn the whole message into '').
     *
     * @dataProvider longQuotedValues
     */
    #[DataProvider('longQuotedValues')]
    public function testLongQuotedValuesAreRedactedWithoutAPcreError(int $size, string $fill, string $quote): void
    {
        $secret = 'SECRETSTART'.str_repeat($fill, intdiv($size, strlen($fill))).'SECRETEND';
        $message = 'before {'.$quote.'password'.$quote.':'.$quote.$secret.$quote.',"note":"after"} tail';

        $out = Scrub::text($message);

        $this->assertSame(PREG_NO_ERROR, preg_last_error(), preg_last_error_msg());
        $this->assertStringContainsString($quote.'password=[redacted]', $out);
        $this->assertStringNotContainsString('SECRETSTART', $out);
        $this->assertStringNotContainsString('SECRETEND', $out);
        $this->assertStringStartsWith('before {', $out);
        $this->assertStringEndsWith(',"note":"after"} tail', $out);
        $this->assertLessThan(100, strlen($out));
    }

    public function testConfiguredValuesAreReplacedLiterallyWhereverTheyAppear(): void
    {
        $out = Scrub::text('535 mailops not allowed (Tr1cky pass) ab', ['mailops', 'Tr1cky pass', 'ab', '']);
        $this->assertStringNotContainsString('mailops', $out);
        $this->assertStringNotContainsString('Tr1cky pass', $out);
        // Under 3 characters: too likely to be ordinary text.
        $this->assertStringContainsString(' ab', $out);
        $this->assertStringContainsString('535', $out);
    }

    public function testPlainTextIsUnchanged(): void
    {
        foreach (['Cannot bypass: tokens expired for users', 'superuser=root rejected', 'passed: 3, compass: north'] as $text) {
            $this->assertSame($text, Scrub::text($text));
        }
        $this->assertSame('Connection could not be established with host mail', Scrub::text('Connection could not be established with host mail'));
    }

    public function testConfiguredValuesMatchLongestFirstAndIncludeThreeCharacters(): void
    {
        self::assertSame(
            '[redacted] [redacted] ab',
            Scrub::text('abcdef abc ab', ['abc', 'abcdef', 'abc', 'ab'])
        );
    }

    public function testFieldsDropCredentialsAndScrubStringsAtEveryDepth(): void
    {
        $input = [
            'api_access_token' => 'top-level API token',
            'password' => 'top-level password',
            'twofactor_secret' => 'top-level 2FA secret',
            'token' => 'top-level token',
            'note' => 'password=hunter2',
            'username' => 'ops',
            'nested' => [
                [
                    'api_access_token' => 'nested API token',
                    'password' => 'nested password',
                    'twofactor_secret' => 'nested 2FA secret',
                    'token' => 'nested token',
                    'note' => 'authToken=xyz123',
                    'values' => ['token=tok_123', 'hello mailops', 42, null],
                ],
            ],
        ];

        self::assertSame([
            'note' => 'password=[redacted]',
            'username' => 'ops',
            'nested' => [
                [
                    'note' => 'authToken=[redacted]',
                    'values' => ['token=[redacted]', 'hello [redacted]', 42, null],
                ],
            ],
        ], Scrub::fields($input, ['mailops']));
    }

    public function testFieldsScrubAStandaloneString(): void
    {
        self::assertSame('password=[redacted]', Scrub::fields('password=hunter2'));
    }

    public static function fieldNames(): array
    {
        return [
            'mixed-case password' => ['Password', []],
            'uppercase token' => ['TOKEN', []],
            'uppercase API access token' => ['API_ACCESS_TOKEN', []],
            'mixed-case two-factor secret' => ['TwoFactor_Secret', []],
            'tokenizer' => ['Tokenizer', ['Tokenizer' => 'value']],
            'password count' => ['passwords_count', ['passwords_count' => 'value']],
        ];
    }

    /** @dataProvider fieldNames */
    #[DataProvider('fieldNames')]
    public function testFieldsMatchCredentialNamesExactlyIgnoringCase(string $key, array $expected): void
    {
        self::assertSame(['nested' => $expected], Scrub::fields(['nested' => [$key => 'value']]));
    }

    public function testFieldsScrubNestedObjectsWithPublicProperties(): void
    {
        $input = ['o' => (object) [
            'password' => 'hunter2',
            'nested' => new class {
                public string $TOKEN = 'bare secret';
                public string $note = 'hello mailops';
                private string $hidden = 'private value';
                protected string $internal = 'protected value';
            },
        ]];

        self::assertSame(['o' => ['nested' => ['note' => 'hello [redacted]']]], Scrub::fields($input, ['mailops']));
    }

    public function testFieldsScrubJsonSerializableOutput(): void
    {
        $input = new class implements \JsonSerializable {
            public string $publicProperty = 'not serialized';

            public function jsonSerialize(): array
            {
                return [
                    'twofactor_secret' => 'bare secret',
                    'nested' => (object) ['Password' => 'hunter2', 'note' => 'token=tok_123'],
                ];
            }
        };

        self::assertSame(['nested' => ['note' => 'token=[redacted]']], Scrub::fields($input));
    }

    public function testFieldsPreserveScalarsAndNull(): void
    {
        foreach ([null, false, true, 42, 1.5] as $value) {
            self::assertSame($value, Scrub::fields($value));
        }
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFieldsMaskSelfReferencingObjects(): void
    {
        ini_set('memory_limit', '64M');
        $value = new \stdClass();
        $value->self = $value;

        self::assertSame(['x' => ['self' => Scrub::MASK]], Scrub::fields(['x' => $value]));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFieldsMaskCyclesInJsonSerializableOutput(): void
    {
        ini_set('memory_limit', '64M');
        $first = new class implements \JsonSerializable {
            public \JsonSerializable $next;

            public function jsonSerialize(): \JsonSerializable
            {
                return $this->next;
            }
        };
        $second = clone $first;
        $first->next = $second;
        $second->next = $first;

        self::assertSame(Scrub::MASK, Scrub::fields($first));
    }

    public function testFieldsScrubSharedObjectsInEachBranch(): void
    {
        $value = (object) ['token' => 'bare secret', 'note' => 'password=hunter2'];

        self::assertSame(
            [['note' => 'password=[redacted]'], ['note' => 'password=[redacted]']],
            Scrub::fields([$value, $value])
        );
    }

    public function testFieldsPreserveRepeatedEnumCases(): void
    {
        self::assertSame(['mcp', 'mcp'], Scrub::fields([Via::Mcp, Via::Mcp]));
    }

    public function testFieldsPreserveRepeatedDates(): void
    {
        $date = new \DateTimeImmutable('2026-11-30T00:00:00Z');

        self::assertSame([$date, $date], Scrub::fields([$date, $date]));
    }

    public function testFieldsMaskValuesPastDepth32(): void
    {
        $input = 'deep value';
        for ($depth = 0; $depth < 40; $depth++) {
            $input = [$input];
        }

        // The root is depth zero. Keep the container at depth 32 and mask its child.
        $expected = Scrub::MASK;
        for ($depth = 0; $depth <= 32; $depth++) {
            $expected = [$expected];
        }

        self::assertSame($expected, Scrub::fields($input));
    }

    public static function credentialFieldNames(): array
    {
        return [
            'client_secret' => ['client_secret'],
            'authToken' => ['authToken'],
            'access_token' => ['access_token'],
            'private_key' => ['private_key'],
            'privateKey' => ['privateKey'],
            'APIKey' => ['APIKey'],
            'x-api-key' => ['x-api-key'],
            'authorization' => ['Authorization'],
            'cookie' => ['cookie'],
            'set-cookie' => ['Set-Cookie'],
            'session' => ['session'],
            'session_id' => ['session_id'],
            'sessionId' => ['sessionId'],
            'refresh.token' => ['refresh.token'],
            'credentials' => ['credentials'],
            'passwd' => ['passwd'],
        ];
    }

    /** @dataProvider credentialFieldNames */
    #[DataProvider('credentialFieldNames')]
    public function testFieldsDropCompoundCredentialNamesAtEveryDepth(string $key): void
    {
        $input = [
            $key => 'top-secret-value',
            'nested' => [[$key => 'top-secret-value', 'keep' => 'ok']],
            'object' => (object) [$key => 'top-secret-value', 'keep' => 'ok'],
        ];

        self::assertSame(
            ['nested' => [['keep' => 'ok']], 'object' => ['keep' => 'ok']],
            Scrub::fields($input)
        );
    }

    public function testFieldsKeepNamesThatOnlyContainACredentialWord(): void
    {
        $input = ['token_count' => 3, 'session_started' => 'yes', 'secretary' => 'Ann', 'username' => 'ops', 'bypass' => 'no'];

        self::assertSame($input, Scrub::fields($input));
    }

    public static function tokenShapes(): array
    {
        return [
            'jwt' => ['seen eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2lnbmF0dXJl ok', 'eyJhbGciOiJIUzI1NiJ9'],
            'jwt short segments' => ['eyJhbGciOiJIUzI1NiJ9.payload.signature', 'payload.signature'],
            'bearer' => ['sent Bearer abcdef0123456789xyz to api', 'abcdef0123456789xyz'],
            'github classic pat' => ['ghp_'.str_repeat('A1b2', 9).' leaked', 'ghp_A1b2'],
            'github oauth' => ['gho_'.str_repeat('Z9y8', 9), 'gho_Z9y8'],
            'github fine-grained pat' => ['github_pat_11ABCDEFG0123456789_abcdefghijklmnopqrstuvwxyz', 'github_pat_11'],
            'stripe live' => ['key sk_live_51ABCDEF used', 'sk_live_51ABCDEF'],
            'stripe restricted' => ['rk_test_51ABCDEFGH', 'rk_test_51'],
            'slack' => ['xoxb-1234567890-abcdefghij', 'xoxb-1234567890'],
            'aws access key' => ['AKIAIOSFODNN7EXAMPLE in env', 'AKIAIOSFODNN7EXAMPLE'],
            'google api key' => ['AIza'.str_repeat('B', 35), 'AIzaBBBB'],
            'openai/anthropic style' => ['sk-ant-api03-'.str_repeat('q', 30), 'sk-ant-api03-qqq'],
            'pem private key' => ["-----BEGIN RSA PRIVATE KEY-----\nMIIEow\n-----END RSA PRIVATE KEY-----", 'MIIEow'],
            'cookie header' => ['Cookie: sid=abc123; theme=dark', 'abc123'],
            'set-cookie header' => ['Set-Cookie: sid=abc123; Path=/', 'abc123'],
            'session key' => ['session_id=s3ss10nvalue', 's3ss10nvalue'],
            'private key value' => ['private_key: MIIEvalue', 'MIIEvalue'],
        ];
    }

    /** @dataProvider tokenShapes */
    #[DataProvider('tokenShapes')]
    public function testTextRedactsWellKnownTokenShapes(string $message, string $secret): void
    {
        $out = Scrub::text($message);

        self::assertStringNotContainsString($secret, $out, $out);
        self::assertStringContainsString(Scrub::MASK, $out);
    }

    public function testTokenShapesAreRedactedInsideNestedFieldValues(): void
    {
        $out = Scrub::fields(['nested' => [(object) ['note' => 'eyJhbGciOiJIUzI1NiJ9.payload.signature']]]);

        self::assertSame(['nested' => [['note' => Scrub::MASK]]], $out);
    }

    public function testFieldsScrubSecretsInArrayKeys(): void
    {
        $out = Scrub::fields(['sk_live_51ABCDEF' => 1, 'mailops-box' => 2, 'plain' => 3], ['mailops']);

        self::assertSame([Scrub::MASK => 1, '[redacted]-box' => 2, 'plain' => 3], $out);
    }

    public function testKeysThatScrubToTheSameNameKeepTheFirstValue(): void
    {
        self::assertSame([Scrub::MASK => 1], Scrub::fields(['sk_live_51ABCDEF' => 1, 'sk_live_51GHIJKL' => 2]));
    }

    public static function evasiveCredentialKeys(): array
    {
        return [
            'upper concatenated secret' => ['CLIENTSECRET'],
            'upper concatenated token' => ['AUTHTOKEN'],
            'lower concatenated' => ['accesstoken'],
            'concatenated api key' => ['myapikey'],
            'concatenated private key' => ['rsaprivatekey'],
            'slash separator' => ['client/secret'],
            'colon separator' => ['client:secret'],
            'unicode hyphen' => ["client\u{2010}secret"],
            'cyrillic a' => ["p\u{0430}ssword"],
            'zero-width space' => ["pass\u{200B}word"],
            'soft hyphen' => ["to\u{00AD}ken"],
            'fullwidth' => ["\u{FF30}\u{FF21}\u{FF33}\u{FF33}\u{FF37}\u{FF2F}\u{FF32}\u{FF24}"],
            'aws secret access key' => ['aws_secret_access_key'],
            'secret key' => ['secret_key'],
            'access key' => ['access_key'],
            'signing key' => ['signing_key'],
            'encryption key' => ['encryptionKey'],
            'passphrase' => ['passphrase'],
            'invalid utf-8' => ["pass\xFFword"],
        ];
    }

    /** @dataProvider evasiveCredentialKeys */
    #[DataProvider('evasiveCredentialKeys')]
    public function testFieldsDropEvasiveCredentialKeys(string $key): void
    {
        self::assertTrue(Scrub::isCredentialKey($key));
        self::assertSame(['keep' => 'ok'], Scrub::fields([$key => 'hunter2', 'keep' => 'ok']));
    }

    public function testFieldsKeepOrdinaryNonAsciiAndLookalikeFreeKeys(): void
    {
        $input = ["\u{65E5}\u{672C}\u{8A9E}" => 1, 'café' => 2, 'monkey' => 3, 'keyboard' => 4, 'compass' => 5, 'tokenizer' => 6];

        self::assertSame($input, Scrub::fields($input));
    }

    public static function moreTokenShapes(): array
    {
        return [
            'gitlab pat' => ['glpat'.'-'.str_repeat('a1', 10), 'glpat-a1a1'],
            'npm token' => ['npm_'.str_repeat('a1B2', 9), 'npm_a1B2'],
            'sendgrid' => ['SG'.'.'.str_repeat('a', 22).'.'.str_repeat('B', 43), 'SG.aaaa'],
            'google oauth' => ['ya29'.'.'.'a0'.str_repeat('x', 22), 'ya29.a0xx'],
            'twilio api key' => ['SK'.str_repeat('0123456789abcdef', 2), 'SK0123456789'],
            'twilio account sid' => ['AC'.str_repeat('0123456789abcdef', 2), 'AC0123456789'],
        ];
    }

    /** @dataProvider moreTokenShapes */
    #[DataProvider('moreTokenShapes')]
    public function testTextRedactsMoreTokenShapes(string $message, string $secret): void
    {
        $out = Scrub::fields(['note' => $message]);

        self::assertStringNotContainsString($secret, $out['note'], $out['note']);
    }

    public function testDateTimeSubclassesAreReducedToAPlainDate(): void
    {
        $date = new ScrubTestSecretDate('2026-01-01T00:00:00Z');

        $out = Scrub::fields(['when' => $date]);

        self::assertSame(\DateTimeImmutable::class, $out['when']::class);
        self::assertSame('2026-01-01T00:00:00+00:00', $out['when']->format(DATE_ATOM));
        self::assertStringNotContainsString('hunter2', json_encode($out));
    }

    public function testMutableDatesBecomeImmutableCopies(): void
    {
        $out = Scrub::fields([new \DateTime('2026-01-01T00:00:00Z')]);

        self::assertSame(\DateTimeImmutable::class, $out[0]::class);
    }

    public function testLargeUnterminatedPemIsRedactedWithoutErasingText(): void
    {
        $message = "before -----BEGIN PRIVATE KEY-----\n".str_repeat("MIIEvQIBADANBgkqhkiG9w0BAQEFAASC\n", 200000);

        $out = Scrub::text($message);

        self::assertSame('before '.Scrub::MASK, $out);
    }

    public function testTerminatedPemKeepsTextAfterTheBlock(): void
    {
        $out = Scrub::text("a -----BEGIN EC PRIVATE KEY-----\nMHcC\n-----END EC PRIVATE KEY----- b -----BEGIN PRIVATE KEY-----\nxyz\n-----END PRIVATE KEY----- c");

        self::assertSame('a [redacted] b [redacted] c', $out);
    }

    public function testAPcreFailureReturnsAStableMarkerInsteadOfEmptyText(): void
    {
        $limit = ini_get('pcre.backtrack_limit');
        $jit = ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');
        try {
            $out = Scrub::text('password=hunter2 and more text');
        } finally {
            ini_set('pcre.backtrack_limit', (string) $limit);
            ini_set('pcre.jit', (string) $jit);
        }

        self::assertSame(Scrub::FAILED, $out);
    }
    public static function homoglyphKeys(): array
    {
        return [
            'mostly cyrillic password' => ["\u{0440}\u{0430}\u{0455}\u{0455}w\u{043E}rd"],
            'cyrillic and greek token' => ["t\u{043E}\u{03BA}\u{0435}n"],
            'cyrillic secret' => ["\u{0455}\u{0435}\u{0441}r\u{0435}t"],
            'all cyrillic secret upper' => ["\u{0405}\u{0415}\u{0421}R\u{0415}T"],
            'greek omicron in cookie' => ["c\u{03BF}\u{03BF}kie"],
        ];
    }

    /** @dataProvider homoglyphKeys */
    #[DataProvider('homoglyphKeys')]
    public function testFieldsDropKeysThatAreMostlyHomoglyphs(string $key): void
    {
        self::assertTrue(Scrub::isCredentialKey($key));
        self::assertSame(['keep' => 'ok'], Scrub::fields([$key => 'hunter2', 'keep' => 'ok']));
    }

    public function testUnrelatedNonAsciiKeysStayEvenWhenSameLength(): void
    {
        $input = ["\u{0434}\u{0430}\u{043D}\u{043D}\u{044B}\u{0435}" => 1, "\u{03C0}\u{03C9}\u{03B4}" => 2, "\u{4EE4}\u{724C}" => 3];

        self::assertSame($input, Scrub::fields($input));
    }

    public function testAMalformedPemHeaderDoesNotShadowARealKey(): void
    {
        $out = Scrub::text("-----BEGIN junk -----BEGIN PRIVATE KEY-----\nMIIEsecret\n-----END PRIVATE KEY----- after");

        self::assertStringNotContainsString('MIIEsecret', $out);
        self::assertSame('-----BEGIN junk '.Scrub::MASK.' after', $out);
    }

    public function testPypiTokensAreRedacted(): void
    {
        $token = 'pypi'.'-'.'AgEIcHlwaS5vcmc'.str_repeat('x', 40);

        self::assertSame('upload with '.Scrub::MASK, Scrub::text('upload with '.$token));
    }
}

final class ScrubTestSecretDate extends \DateTime
{
    public string $password = 'hunter2';
}
