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

namespace Alengo\SuluHttpCacheBundle\Tests\Unit\EventSubscriber;

use Alengo\SuluHttpCacheBundle\EventSubscriber\StripQueryParametersSubscriber;
use FOS\HttpCache\SymfonyCache\CacheEvent;
use FOS\HttpCache\SymfonyCache\CacheInvalidation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Every query parameter the proxy does not remove becomes part of the cache key: with a deny list, any unknown
 * parameter (`?x=1`, `?x=2`, …) means a new cache entry and a full render of the page. The allow-list mode (empty deny
 * list) removes everything except the parameters allowed globally or for the request path.
 */
#[CoversClass(StripQueryParametersSubscriber::class)]
final class StripQueryParametersSubscriberTest extends TestCase
{
    public function testTheDefaultDenyListRemovesTrackingParametersOnly(): void
    {
        $request = $this->handle(new StripQueryParametersSubscriber(), Request::create('/de?utm_source=newsletter&gclid=abc&page=2'));

        self::assertSame(['page' => '2'], $request->query->all());
        self::assertSame('page=2', $request->server->get('QUERY_STRING'));
    }

    public function testAnEmptyDenyListRemovesEveryParameter(): void
    {
        $request = $this->handle(new StripQueryParametersSubscriber([]), Request::create('/de/unternehmen?zz123=1&page=2'));

        self::assertSame([], $request->query->all());
        self::assertSame('', $request->server->get('QUERY_STRING'));
        self::assertSame('http://localhost/de/unternehmen', $request->getUri());
    }

    public function testRandomParametersShareTheCacheKeyOfThePage(): void
    {
        $subscriber = new StripQueryParametersSubscriber([]);

        $first = $this->handle($subscriber, Request::create('/de?zz1=1'));
        $second = $this->handle($subscriber, Request::create('/de?zz2=2&foo[bar]=baz'));

        self::assertSame($first->getUri(), $second->getUri());
    }

    public function testTheGlobalAllowListKeepsParametersOnEveryPath(): void
    {
        $request = $this->handle(new StripQueryParametersSubscriber([], ['q']), Request::create('/de/page?q=holz&zz=1'));

        self::assertSame(['q' => 'holz'], $request->query->all());
    }

    public function testThePathAllowListKeepsParametersOnlyOnMatchingPaths(): void
    {
        $subscriber = new StripQueryParametersSubscriber([], [], ['^/[a-z]{2}/search(\.[a-z]+)?$' => ['q']]);

        self::assertSame(['q' => 'holz'], $this->handle($subscriber, Request::create('/de/search?q=holz&zz=1'))->query->all());
        // the same parameter on a page is removed: `?q=<random>` must not create new cache entries of pages
        self::assertSame([], $this->handle($subscriber, Request::create('/de/unternehmen?q=holz'))->query->all());
    }

    public function testPatternsOfAllMatchingPathsAreCombined(): void
    {
        $subscriber = new StripQueryParametersSubscriber([], ['q'], [
            '^/media/' => ['v'],
            '^/media/[0-9]+/download/' => ['inline', 'no-count'],
        ]);

        $request = $this->handle($subscriber, Request::create('/media/12/download/a.pdf?v=3&inline=1&no-count=1&q=x&zz=1'));

        self::assertSame(['v' => '3', 'inline' => '1', 'no-count' => '1', 'q' => 'x'], $request->query->all());
    }

    public function testAWildcardKeepsEveryParameterOfAPath(): void
    {
        $subscriber = new StripQueryParametersSubscriber([], [], ['^/authorize$' => ['.*']]);
        $query = 'response_type=code&client_id=abc&redirect_uri=https%3A%2F%2Fexample.org%2Fcb&state=xyz&code_challenge=c';

        $request = $this->handle($subscriber, Request::create('/authorize?' . $query));

        self::assertSame(['response_type', 'client_id', 'redirect_uri', 'state', 'code_challenge'], \array_keys($request->query->all()));
    }

    public function testRequestsThatAreNeverCachedKeepTheirParameters(): void
    {
        $subscriber = new StripQueryParametersSubscriber([]);

        $post = $this->handle($subscriber, Request::create('/formdata/save?zz=1', 'POST'));
        $head = $this->handle($subscriber, Request::create('/de?zz=1', 'HEAD'));

        self::assertSame(['zz' => '1'], $post->query->all());
        // HEAD is answered from the cache like GET
        self::assertSame([], $head->query->all());
    }

    public function testAnInvalidPathPatternIsIgnored(): void
    {
        $subscriber = new StripQueryParametersSubscriber([], [], ['^/(broken' => ['.*'], '^/media/' => ['v']]);

        self::assertSame([], $this->handle($subscriber, Request::create('/broken?zz=1'))->query->all());
        self::assertSame(['v' => '2'], $this->handle($subscriber, Request::create('/media/1/download/a.pdf?v=2'))->query->all());
    }

    public function testAPathPatternMayContainQuantifiersAndHashes(): void
    {
        $subscriber = new StripQueryParametersSubscriber([], [], ['^/[a-z]{2}/_fragment/(?#cached fragments)' => ['label']]);

        self::assertSame(['label' => 'x'], $this->handle($subscriber, Request::create('/de/_fragment/countdown?label=x&zz=1'))->query->all());
    }

    private function handle(StripQueryParametersSubscriber $subscriber, Request $request): Request
    {
        $subscriber->preHandle(new CacheEvent($this->createStub(CacheInvalidation::class), $request));

        return $request;
    }
}
