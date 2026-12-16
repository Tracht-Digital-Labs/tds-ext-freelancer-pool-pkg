<?php
declare(strict_types=1);

namespace Tds\Ext\FreelancerPool\Tests;

use PHPUnit\Framework\TestCase;
use Tds\Ext\FreelancerPool\Domain\PoolEntry;

/** The public form's rules: what a sign-up must carry and what it may not. */
final class PoolEntryTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function valid(array $override = []): array
    {
        return array_merge([
            'name' => 'Erika Muster',
            'email' => 'Erika@Example.org',
            'skills' => 'React, TypeScript, PHP',
            'links' => ['https://www.linkedin.com/in/erika-muster'],
            'consent' => true,
        ], $override);
    }

    public function testAcceptsACompleteSignUpAndNormalisesTheEmail(): void
    {
        $entry = PoolEntry::fromInput(self::valid([
            'phone' => '+49 40 123456',
            'location' => 'Hamburg',
            'work_mode' => 'both',
            'message' => 'Gern auch längere Projekte.',
            'lang' => 'en',
        ]));

        self::assertInstanceOf(PoolEntry::class, $entry);
        self::assertSame('erika@example.org', $entry->email);
        self::assertSame('both', $entry->workMode);
        self::assertSame('en', $entry->lang);
    }

    public function testProfileLinksAreOptional(): void
    {
        $entry = PoolEntry::fromInput(self::valid(['links' => []]));
        self::assertInstanceOf(PoolEntry::class, $entry);
        self::assertSame([], $entry->links);
    }

    public function testConsentMustBeALiteralTrue(): void
    {
        self::assertSame('consent', PoolEntry::fromInput(self::valid(['consent' => 'true'])));
        self::assertSame('consent', PoolEntry::fromInput(self::valid(['consent' => 1])));
        self::assertSame('consent', PoolEntry::fromInput(self::valid(['consent' => null])));
    }

    public function testNamesTheFirstInvalidField(): void
    {
        self::assertSame('name', PoolEntry::fromInput(self::valid(['name' => 'E'])));
        self::assertSame('email', PoolEntry::fromInput(self::valid(['email' => 'kein-mail'])));
        self::assertSame('skills', PoolEntry::fromInput(self::valid(['skills' => ' '])));
        self::assertSame('work_mode', PoolEntry::fromInput(self::valid(['work_mode' => 'hybrid'])));
        self::assertSame('phone', PoolEntry::fromInput(self::valid(['phone' => 'ruf mich an'])));
    }

    public function testOnlyAcceptsWebLinks(): void
    {
        self::assertSame('links', PoolEntry::fromInput(self::valid(['links' => ['javascript:alert(1)']])));
        self::assertSame('links', PoolEntry::fromInput(self::valid(['links' => ['ftp://example.org/cv']])));
        self::assertSame('links', PoolEntry::fromInput(self::valid(['links' => 'https://example.org'])));
    }

    public function testDropsBlankAndDuplicateLinksAndCapsTheCount(): void
    {
        $entry = PoolEntry::fromInput(self::valid([
            'links' => ['', 'https://github.com/erika', 'https://github.com/erika', '  '],
        ]));
        self::assertInstanceOf(PoolEntry::class, $entry);
        self::assertSame(['https://github.com/erika'], $entry->links);

        $six = array_map(static fn (int $i): string => "https://example.org/{$i}", range(1, 6));
        self::assertSame('links', PoolEntry::fromInput(self::valid(['links' => $six])));
    }
}
