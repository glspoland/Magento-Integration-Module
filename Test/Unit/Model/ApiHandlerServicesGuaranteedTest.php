<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Test\Unit\Model;

use GlsPoland\Shipping\Config\Config;
use GlsPoland\Shipping\Helper\CarrierHelper;
use GlsPoland\Shipping\Helper\DateHelper;
use GlsPoland\Shipping\Model\ApiHandler;
use GlsPoland\Shipping\Model\Cache;
use GlsPoland\Shipping\Model\ServiceBOOL;
use GlsPoland\Shipping\Model\ServiceBOOLFactory;
use GlsPoland\Shipping\Service\Soap\SoapRequest;
use InvalidArgumentException;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;
use TypeError;

class ApiHandlerServicesGuaranteedTest extends TestCase
{
    /** @var SoapRequest&MockObject */
    private SoapRequest $soapRequest;

    /** @var Config&MockObject */
    private Config $config;

    /** @var ServiceBOOLFactory&MockObject */
    private ServiceBOOLFactory $serviceBOOLFactory;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->soapRequest = $this->createMock(SoapRequest::class);
        $this->config = $this->createMock(Config::class);
        $this->config->method('getWsdl')->willReturn('https://example.invalid/prod?wsdl');

        // Behaves like the generated factory: ObjectManager passes the array as named arguments.
        $this->serviceBOOLFactory = $this->createMock(ServiceBOOLFactory::class);
        $this->serviceBOOLFactory->method('create')->willReturnCallback(
            static fn (array $data = []) => new ServiceBOOL(...$data)
        );
    }

    /**
     * @param Cache $cache
     * @return ApiHandler
     */
    private function createApiHandler(Cache $cache): ApiHandler
    {
        return new ApiHandler(
            $this->soapRequest,
            $this->config,
            $this->createMock(DateHelper::class),
            $this->createMock(CarrierHelper::class),
            $cache,
            $this->serviceBOOLFactory
        );
    }

    /**
     * @return ServiceBOOL
     */
    private function createServiceBOOL(): ServiceBOOL
    {
        return new ServiceBOOL(
            cod: true,
            cod_amount: 12.5,
            exw: false,
            rod: false,
            pod: false,
            exc: false,
            ident: false,
            daw: false,
            ps: true,
            pr: false,
            s10: true,
            s12: false,
            sat: true,
            ow: false,
            srs: false,
            sds: true
        );
    }

    /**
     * @return void
     */
    public function testCacheHitSkipsSoapCall(): void
    {
        $serviceBOOL = $this->createServiceBOOL();
        $cache = $this->createMock(Cache::class);
        $cache->method('loadCache')->willReturn(get_object_vars($serviceBOOL));
        $cache->expects($this->never())->method('updateCache');
        $this->soapRequest->expects($this->never())->method('getServicesGuaranteed');

        $this->assertEquals($serviceBOOL, $this->createApiHandler($cache)->getServicesGuaranteed('00-950'));
    }

    /**
     * @return void
     */
    public function testCacheMissCallsSoapOnceWithShortTimeoutAndStoresResult(): void
    {
        $serviceBOOL = $this->createServiceBOOL();
        $timeoutBefore = ini_get('default_socket_timeout');
        $timeoutDuringCall = null;

        $cache = $this->createMock(Cache::class);
        $cache->method('loadCache')->willReturn(null);
        $cache->expects($this->once())
            ->method('updateCache')
            ->with(
                get_object_vars($serviceBOOL),
                $this->isType('string'),
                ApiHandler::SERVICES_GUARANTEED_CACHE_LIFETIME
            );
        $this->soapRequest->expects($this->once())
            ->method('getServicesGuaranteed')
            ->with('00-950')
            ->willReturnCallback(function () use ($serviceBOOL, &$timeoutDuringCall) {
                $timeoutDuringCall = ini_get('default_socket_timeout');

                return $serviceBOOL;
            });

        $this->assertSame($serviceBOOL, $this->createApiHandler($cache)->getServicesGuaranteed('00-950'));
        $this->assertSame((string)ApiHandler::RATE_REQUEST_TIMEOUT, $timeoutDuringCall);
        $this->assertSame($timeoutBefore, ini_get('default_socket_timeout'), 'Timeout must be restored.');
    }

    /**
     * @return void
     */
    public function testTimeoutIsRestoredWhenTheLookupThrows(): void
    {
        $timeoutBefore = ini_get('default_socket_timeout');
        $cache = $this->createMock(Cache::class);
        $this->soapRequest->method('getServicesGuaranteed')->willThrowException(new RuntimeException('boom'));

        try {
            $this->createApiHandler($cache)->getServicesGuaranteed('00-950');
            $this->fail('The exception should propagate.');
        } catch (RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $this->assertSame($timeoutBefore, ini_get('default_socket_timeout'));
    }

    /**
     * @return void
     */
    public function testFailedLookupIsCachedBriefly(): void
    {
        $cache = $this->createMock(Cache::class);
        $cache->method('loadCache')->willReturn(null);
        $cache->expects($this->once())
            ->method('updateCache')
            ->with([], $this->isType('string'), ApiHandler::SERVICES_GUARANTEED_FAILURE_CACHE_LIFETIME);
        $this->soapRequest->expects($this->once())->method('getServicesGuaranteed')->willReturn(null);

        $this->assertNull($this->createApiHandler($cache)->getServicesGuaranteed('00-950'));
    }

    /**
     * @return void
     */
    public function testRecentFailureSkipsSoapCall(): void
    {
        $cache = $this->createMock(Cache::class);
        $cache->method('loadCache')->willReturn([]);
        $this->soapRequest->expects($this->never())->method('getServicesGuaranteed');

        $this->assertNull($this->createApiHandler($cache)->getServicesGuaranteed('00-950'));
    }

    /**
     * @return array<string, array{0: Throwable}>
     */
    public static function cacheReadErrorProvider(): array
    {
        return [
            'corrupt json' => [new InvalidArgumentException('Unable to unserialize value.')],
            'scalar json (loadCache return type)' => [new TypeError('Return value must be of type ?array')],
            'cache backend down' => [new RuntimeException('Connection refused')],
        ];
    }

    /**
     * @dataProvider cacheReadErrorProvider
     * @param Throwable $error
     * @return void
     */
    public function testUnreadableCacheIsAMiss(Throwable $error): void
    {
        $serviceBOOL = $this->createServiceBOOL();
        $cache = $this->createMock(Cache::class);
        $cache->method('loadCache')->willThrowException($error);
        $this->soapRequest->expects($this->once())->method('getServicesGuaranteed')->willReturn($serviceBOOL);

        $this->assertSame($serviceBOOL, $this->createApiHandler($cache)->getServicesGuaranteed('00-950'));
    }

    /**
     * @return void
     */
    public function testUnusableCachedDataIsAMiss(): void
    {
        $serviceBOOL = $this->createServiceBOOL();
        $cache = $this->createMock(Cache::class);
        $cache->method('loadCache')->willReturn(['unexpected' => 'shape']);
        $this->soapRequest->expects($this->once())->method('getServicesGuaranteed')->willReturn($serviceBOOL);

        $this->assertSame($serviceBOOL, $this->createApiHandler($cache)->getServicesGuaranteed('00-950'));
    }

    /**
     * @return void
     */
    public function testCacheWriteErrorDoesNotFailTheRateRequest(): void
    {
        $serviceBOOL = $this->createServiceBOOL();
        $cache = $this->createMock(Cache::class);
        $cache->method('updateCache')->willThrowException(new RuntimeException('Connection refused'));
        $this->soapRequest->method('getServicesGuaranteed')->willReturn($serviceBOOL);

        $this->assertSame($serviceBOOL, $this->createApiHandler($cache)->getServicesGuaranteed('00-950'));
    }

    /**
     * @return void
     */
    public function testCacheIdIsPerExactPostcode(): void
    {
        $ids = [];
        $cache = $this->createMock(Cache::class);
        $cache->method('loadCache')->willReturnCallback(function (string $id) use (&$ids) {
            $ids[] = $id;

            return null;
        });
        $apiHandler = $this->createApiHandler($cache);

        $apiHandler->getServicesGuaranteed('00-950');
        $apiHandler->getServicesGuaranteed('00-950');
        $apiHandler->getServicesGuaranteed('00950');

        $this->assertSame($ids[0], $ids[1]);
        $this->assertNotSame($ids[0], $ids[2], 'GLS is called with the raw postcode, so spellings are not merged.');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_]+$/', $ids[0]);
    }

    /**
     * Real Model\Cache + JSON serializer: what is stored can be rebuilt with the same types.
     *
     * @return void
     */
    public function testJsonRoundTripThroughRealCache(): void
    {
        $storage = [];
        $cacheBackend = $this->createMock(CacheInterface::class);
        $cacheBackend->method('save')->willReturnCallback(
            function ($data, $identifier) use (&$storage) {
                $storage[$identifier] = $data;

                return true;
            }
        );
        $cacheBackend->method('load')->willReturnCallback(
            function ($identifier) use (&$storage) {
                return $storage[$identifier] ?? false;
            }
        );

        $serviceBOOL = $this->createServiceBOOL();
        $this->soapRequest->expects($this->once())->method('getServicesGuaranteed')->willReturn($serviceBOOL);
        $apiHandler = $this->createApiHandler(new Cache($cacheBackend, new Json()));

        $first = $apiHandler->getServicesGuaranteed('00-950');
        $second = $apiHandler->getServicesGuaranteed('00-950');

        $this->assertSame($serviceBOOL, $first);
        $this->assertNotSame($first, $second, 'Second result must come from the cache.');
        $this->assertEquals($serviceBOOL, $second);
        $this->assertSame(12.5, $second->getCodAmount());
        $this->assertTrue($second->getS10());
        $this->assertFalse($second->getS12());
        $this->assertNull($second->cdx_amount);
    }
}
