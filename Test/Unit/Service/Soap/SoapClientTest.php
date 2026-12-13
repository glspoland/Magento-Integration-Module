<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Test\Unit\Service\Soap;

use GlsPoland\Shipping\Config\Config;
use GlsPoland\Shipping\Service\Soap\SoapClient;
use Magento\Framework\Webapi\Soap\ClientFactory;
use PHPUnit\Framework\TestCase;
use SoapClient as PhpSoapClient;

class SoapClientTest extends TestCase
{
    /**
     * @return void
     */
    public function testClientsAreCreatedWithConnectionTimeout(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('getWsdl')->willReturn('https://example.invalid/default?wsdl');
        $receivedOptions = [];

        $factory = $this->createMock(ClientFactory::class);
        $factory->expects($this->exactly(2))
            ->method('create')
            ->willReturnCallback(function (string $wsdl, array $options) use (&$receivedOptions) {
                $receivedOptions[$wsdl] = $options;

                return $this->createMock(PhpSoapClient::class);
            });

        $client = new SoapClient($config, $factory);
        $client->configureClient('https://example.invalid/sandbox?wsdl');

        $this->assertCount(2, $receivedOptions);

        foreach ($receivedOptions as $options) {
            $this->assertSame(SoapClient::CONNECTION_TIMEOUT, $options['connection_timeout'] ?? null);
            $this->assertGreaterThan(0, $options['connection_timeout']);
            $this->assertSame(1, $options['trace']);
        }
    }
}
