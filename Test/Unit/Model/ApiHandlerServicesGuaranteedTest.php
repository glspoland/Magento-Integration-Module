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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ApiHandlerServicesGuaranteedTest extends TestCase
{
    /** @var SoapRequest&MockObject */
    private SoapRequest $soapRequest;

    /** @var Cache&MockObject */
    private Cache $cache;

    /** @var ServiceBOOLFactory&MockObject */
    private ServiceBOOLFactory $serviceBOOLFactory;

    /** @var ApiHandler */
    private ApiHandler $apiHandler;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->soapRequest = $this->createMock(SoapRequest::class);
        $this->cache = $this->createMock(Cache::class);
        $this->serviceBOOLFactory = $this->createMock(ServiceBOOLFactory::class);
        $config = $this->createMock(Config::class);
        $config->method('getWsdl')->willReturn('https://example.invalid/prod?wsdl');

        $this->apiHandler = new ApiHandler(
            $this->soapRequest,
            $config,
            $this->createMock(DateHelper::class),
            $this->createMock(CarrierHelper::class),
            $this->cache,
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
            cod_amount: 0.0,
            exw: false,
            rod: false,
            pod: false,
            exc: false,
            ident: false,
            daw: false,
            ps: true,
            pr: false,
            s10: true,
            s12: true,
            sat: false,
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
        $cached = get_object_vars($serviceBOOL);

        $this->cache->method('loadCache')->willReturn($cached);
        $this->serviceBOOLFactory->expects($this->once())->method('create')->with($cached)->willReturn($serviceBOOL);
        $this->soapRequest->expects($this->never())->method('getServicesGuaranteed');
        $this->cache->expects($this->never())->method('updateCache');

        $this->assertSame($serviceBOOL, $this->apiHandler->getServicesGuaranteed('00-950'));
    }

    /**
     * @return void
     */
    public function testCacheMissCallsSoapOnceWithShortTimeoutAndStoresResult(): void
    {
        $serviceBOOL = $this->createServiceBOOL();
        $timeoutBefore = ini_get('default_socket_timeout');
        $timeoutDuringCall = null;

        $this->cache->method('loadCache')->willReturn(null);
        $this->soapRequest->expects($this->once())
            ->method('getServicesGuaranteed')
            ->with('00-950')
            ->willReturnCallback(function () use ($serviceBOOL, &$timeoutDuringCall) {
                $timeoutDuringCall = ini_get('default_socket_timeout');

                return $serviceBOOL;
            });
        $this->cache->expects($this->once())
            ->method('updateCache')
            ->with(
                get_object_vars($serviceBOOL),
                $this->stringContains('_00950'),
                ApiHandler::SERVICES_GUARANTEED_CACHE_LIFETIME
            );

        $this->assertSame($serviceBOOL, $this->apiHandler->getServicesGuaranteed('00-950'));
        $this->assertSame((string)ApiHandler::RATE_REQUEST_TIMEOUT, $timeoutDuringCall);
        $this->assertSame($timeoutBefore, ini_get('default_socket_timeout'), 'Timeout must be restored.');
    }

    /**
     * @return void
     */
    public function testFailedLookupIsNotCached(): void
    {
        $this->cache->method('loadCache')->willReturn(null);
        $this->soapRequest->expects($this->once())->method('getServicesGuaranteed')->willReturn(null);
        $this->cache->expects($this->never())->method('updateCache');

        $this->assertNull($this->apiHandler->getServicesGuaranteed('00-950'));
    }

    /**
     * @return void
     */
    public function testCacheIdIsPerPostcode(): void
    {
        $ids = [];
        $this->cache->method('loadCache')->willReturnCallback(function (string $id) use (&$ids) {
            $ids[] = $id;

            return null;
        });

        $this->apiHandler->getServicesGuaranteed('00-950');
        $this->apiHandler->getServicesGuaranteed('00950');
        $this->apiHandler->getServicesGuaranteed('31-000');

        $this->assertSame($ids[0], $ids[1]);
        $this->assertNotSame($ids[0], $ids[2]);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_]+$/', $ids[0]);
    }
}
