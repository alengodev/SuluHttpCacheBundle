<?php

declare(strict_types=1);

/*
 * This file is part of Alengo\SuluHttpCacheBundle.
 *
 * (c) alengo
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Alengo\SuluHttpCacheBundle\Tests\Unit\Matcher;

use Alengo\SuluHttpCacheBundle\Matcher\NamePatternMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NamePatternMatcher::class)]
final class NamePatternMatcherTest extends TestCase
{
    public function testAPatternMatchesTheWholeNameCaseInsensitively(): void
    {
        $regex = NamePatternMatcher::compile(['utm_.*', 'v']);

        self::assertNotNull($regex);
        self::assertSame(1, \preg_match($regex, 'UTM_Source'));
        self::assertSame(1, \preg_match($regex, 'v'));
        self::assertSame(0, \preg_match($regex, 'vv'));
        self::assertSame(0, \preg_match($regex, 'my_utm_source'));
    }

    /**
     * PHP keeps a newline in a parameter name ("?a%0Ab=1"). The name must still be matched as a whole: "." has to
     * cover the newline and the end anchor must not stop before a trailing one.
     */
    public function testNewlinesInANameAreMatchedLikeAnyOtherCharacter(): void
    {
        $everything = NamePatternMatcher::compile(['.*']);
        $exact = NamePatternMatcher::compile(['v']);

        self::assertNotNull($everything);
        self::assertNotNull($exact);
        self::assertSame(1, \preg_match($everything, "a\nb"));
        self::assertSame(0, \preg_match($exact, "v\n"));
    }

    public function testInvalidPatternsAreSkipped(): void
    {
        self::assertNull(NamePatternMatcher::compile(['(', 'a/b']));
        self::assertSame(1, \preg_match((string) NamePatternMatcher::compile(['(', 'q']), 'q'));
    }
}
