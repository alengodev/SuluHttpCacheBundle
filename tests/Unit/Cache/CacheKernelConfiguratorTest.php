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

namespace Alengo\SuluHttpCacheBundle\Tests\Unit\Cache;

use Alengo\SuluHttpCacheBundle\Cache\CacheKernelConfigurator;
use Alengo\SuluHttpCacheBundle\DependencyInjection\Configuration;
use FOS\HttpCache\SymfonyCache\CacheEvent;
use FOS\HttpCache\SymfonyCache\CacheInvalidation;
use FOS\HttpCache\SymfonyCache\Events;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Yaml\Yaml;

/**
 * The cache kernel is wired before the container exists: the configurator reads config/packages/alengo_http_cache.yaml
 * itself. The path allow list must arrive there unchanged (regex keys with "-", "{2}", "\.").
 */
#[CoversClass(CacheKernelConfigurator::class)]
#[CoversClass(Configuration::class)]
final class CacheKernelConfiguratorTest extends TestCase
{
    private const CONFIG = <<<'YAML'
        alengo_http_cache:
            strip_query_parameters:
                deny_list: []
                path_allow_list:
                    '^/[a-z]{2}/search(\.[a-z]+)?$': ['q']
                    '^/media/[0-9]+/download/': ['v', 'no-count']
            cta_interests:
                enabled: false
            cta_referer:
                enabled: false

        when@prod:
            alengo_http_cache:
                strip_query_parameters:
                    path_allow_list:
                        '^/authorize$': ['.*']
        YAML;

    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = \sys_get_temp_dir() . '/alengo-http-cache-' . \bin2hex(\random_bytes(4));
        \mkdir($this->projectDir . '/config/packages', 0777, true);
        \file_put_contents($this->projectDir . '/config/packages/alengo_http_cache.yaml', self::CONFIG);
    }

    protected function tearDown(): void
    {
        \unlink($this->projectDir . '/config/packages/alengo_http_cache.yaml');
        \rmdir($this->projectDir . '/config/packages');
        \rmdir($this->projectDir . '/config');
        \rmdir($this->projectDir);
    }

    public function testThePathAllowListOfTheConfigFileIsApplied(): void
    {
        $dispatcher = $this->dispatcher('dev');

        self::assertSame(['q' => 'holz'], $this->query($dispatcher, '/de/search?q=holz&zz=1'));
        self::assertSame([], $this->query($dispatcher, '/de/unternehmen?q=holz'));
        self::assertSame(['v' => '2', 'no-count' => '1'], $this->query($dispatcher, '/media/7/download/a.pdf?v=2&no-count=1&zz=1'));
        // only in the "when@prod" block
        self::assertSame([], $this->query($dispatcher, '/authorize?client_id=abc'));
    }

    public function testTheEnvironmentBlockAddsPaths(): void
    {
        $dispatcher = $this->dispatcher('prod');

        self::assertSame(['client_id' => 'abc', 'state' => 'x'], $this->query($dispatcher, '/authorize?client_id=abc&state=x'));
        self::assertSame(['q' => 'holz'], $this->query($dispatcher, '/de/search?q=holz&zz=1'));
    }

    public function testTheConfigurationTreeKeepsTheRegexKeys(): void
    {
        $parsed = Yaml::parse(self::CONFIG);
        self::assertIsArray($parsed);

        $config = (new Processor())->processConfiguration(new Configuration(), [$parsed['alengo_http_cache']]);

        self::assertSame([
            '^/[a-z]{2}/search(\.[a-z]+)?$' => ['q'],
            '^/media/[0-9]+/download/' => ['v', 'no-count'],
        ], $config['strip_query_parameters']['path_allow_list']);
    }

    private function dispatcher(string $env): EventDispatcher
    {
        $dispatcher = new EventDispatcher();
        (new CacheKernelConfigurator())->configure($dispatcher, $this->projectDir, $env);

        return $dispatcher;
    }

    /**
     * @return array<string, mixed>
     */
    private function query(EventDispatcher $dispatcher, string $uri): array
    {
        $request = Request::create($uri);
        $dispatcher->dispatch(new CacheEvent($this->createStub(CacheInvalidation::class), $request), Events::PRE_HANDLE);

        return $request->query->all();
    }
}
