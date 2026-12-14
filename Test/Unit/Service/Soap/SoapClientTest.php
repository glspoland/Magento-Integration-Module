<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Test\Unit\Service\Soap;

use GlsPoland\Shipping\Config\Config;
use GlsPoland\Shipping\Model\ApiHandler;
use GlsPoland\Shipping\Service\Soap\SoapClient;
use Magento\Framework\Webapi\Soap\ClientFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SoapClient as PhpSoapClient;
use SoapFault;

class SoapClientTest extends TestCase
{
    private const DEFAULT_WSDL = 'https://example.invalid/default?wsdl';

    /** @var Config&MockObject */
    private Config $config;

    /** @var ClientFactory&MockObject */
    private ClientFactory $factory;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->config = $this->createMock(Config::class);
        $this->config->method('getWsdl')->willReturn(self::DEFAULT_WSDL);
        $this->factory = $this->createMock(ClientFactory::class);
    }

    /**
     * @return void
     */
    public function testConstructorDoesNotLoadTheWsdl(): void
    {
        $this->factory->expects($this->never())->method('create');

        new SoapClient($this->config, $this->factory);
    }

    /**
     * @return void
     */
    public function testClientIsBuiltOnceOnFirstUseWithTimeouts(): void
    {
        $phpClient = $this->createMock(PhpSoapClient::class);
        $this->factory->expects($this->once())
            ->method('create')
            ->with(
                self::DEFAULT_WSDL,
                $this->callback(function (array $options): bool {
                    $this->assertSame(SoapClient::CONNECTION_TIMEOUT, $options['connection_timeout'] ?? null);
                    $this->assertSame(1, $options['trace'] ?? null);

                    return true;
                })
            )
            ->willReturn($phpClient);

        $client = new SoapClient($this->config, $this->factory);

        $this->assertSame($phpClient, $client->getSoapClient());
        $this->assertSame($phpClient, $client->getSoapClient());
    }

    /**
     * @return void
     */
    public function testConnectTimeoutDoesNotExceedRateReadBudget(): void
    {
        $this->assertGreaterThan(0, SoapClient::CONNECTION_TIMEOUT);
        $this->assertLessThanOrEqual(ApiHandler::RATE_REQUEST_TIMEOUT, SoapClient::CONNECTION_TIMEOUT);
    }

    /**
     * @return void
     */
    public function testExplicitWsdlBuildsADedicatedClient(): void
    {
        $this->factory->expects($this->once())
            ->method('create')
            ->with('https://example.invalid/sandbox?wsdl', $this->arrayHasKey('connection_timeout'))
            ->willReturn($this->createMock(PhpSoapClient::class));

        $client = new SoapClient($this->config, $this->factory);
        $sandbox = $client->configureClient('https://example.invalid/sandbox?wsdl');

        $this->assertSame($sandbox, $client->getSoapClient());
    }

    /**
     * @return void
     */
    public function testFailedBuildIsNotRetriedInTheSameRequest(): void
    {
        $fault = new SoapFault('WSDL', 'SOAP-ERROR: Parsing WSDL: Couldn\'t load');
        $this->factory->expects($this->once())->method('create')->willThrowException($fault);

        $client = new SoapClient($this->config, $this->factory);

        foreach ([1, 2] as $attempt) {
            try {
                $client->getSoapClient();
                $this->fail('Expected the WSDL failure to be thrown on attempt ' . $attempt);
            } catch (SoapFault $e) {
                $this->assertSame($fault, $e);
            }
        }
    }
}
