<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Tests\unit;

use ErnestDefoe\Lookout\Support\CustomDomains;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A member host may never answer for a name another site on the box serves (nginx server_name forms). */
class ShadowsTest extends TestCase
{
    private const NAMES = ['community.forumwright.com', '*.wild.example', '.dot.example', 'pre.*', '~^[a-z0-9]+\.demo\.ernestdefoe\.dev$'];

    /** @return iterable<string, array{string, bool}> */
    public static function cases(): iterable
    {
        yield 'exact' => ['community.forumwright.com', true];
        yield 'a sibling is fine' => ['status.forumwright.com', false];
        yield 'wildcard' => ['a.b.wild.example', true];
        yield 'wildcard parent itself is fine' => ['wild.example', false];
        yield 'dot form, the name' => ['dot.example', true];
        yield 'dot form, a sub' => ['x.dot.example', true];
        yield 'prefix wildcard' => ['pre.anything.com', true];
        yield 'regex' => ['shop.demo.ernestdefoe.dev', true];
        yield 'regex miss' => ['shop.demo2.ernestdefoe.dev', false];
        yield 'unrelated' => ['status.myforum.com', false];
    }

    #[DataProvider('cases')]
    public function test_shadows(string $host, bool $hit): void
    {
        $this->assertSame($hit, CustomDomains::shadows($host, self::NAMES));
    }

    public function test_a_regex_keeps_its_case_and_a_broken_one_matches_nothing(): void
    {
        $this->assertTrue(CustomDomains::shadows('abc.example.com', ['~^\D+$']));
        $this->assertFalse(CustomDomains::shadows('123', ['~^\D+$']), 'lowercased it would read ~^\d+$ and match');
        $this->assertFalse(CustomDomains::shadows('x.example.com', ['~(broken']));
    }
}
