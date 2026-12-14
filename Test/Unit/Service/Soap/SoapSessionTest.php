<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Test\Unit\Service\Soap;

use GlsPoland\Shipping\Config\Config;
use GlsPoland\Shipping\Model\Log;
use GlsPoland\Shipping\Service\Soap\SoapClient;
use GlsPoland\Shipping\Service\Soap\SoapSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SoapClient as PhpSoapClient;

class SoapSessionTest extends TestCase
{
    /** @var PhpSoapClient&MockObject */
    private PhpSoapClient $phpSoapClient;

    /** @var SoapClient&MockObject */
    private SoapClient $soapClient;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->phpSoapClient = $this->createMock(PhpSoapClient::class);
        $this->soapClient = $this->createMock(SoapClient::class);
        $this->soapClient->method('getSoapClient')->willReturn($this->phpSoapClient);
        $this->soapClient->method('configureClient')->willReturn($this->phpSoapClient);
    }

    /**
     * @return SoapSession
     */
    private function createSession(): SoapSession
    {
        return new SoapSession($this->soapClient, $this->createMock(Config::class), $this->createMock(Log::class));
    }

    /**
     * @return void
     */
    public function testLogoutWithoutSessionMakesNoSoapCall(): void
    {
        $this->phpSoapClient->expects($this->never())->method('__soapCall');

        $session = $this->createSession();

        $this->assertFalse($session->logout());
        unset($session); // __destruct also logs out: still no call
    }

    /**
     * @return void
     */
    public function testLogoutWithSessionCallsAdeLogoutOnce(): void
    {
        $this->phpSoapClient->expects($this->once())
            ->method('__soapCall')
            ->with('adeLogout', ['parameters' => ['session' => 'abc123']])
            ->willReturn((object)['return' => (object)['session' => 'abc123']]);

        $session = $this->createSession();
        $session->setSoapSession('abc123');

        $this->assertTrue($session->logout());
        unset($session); // session cleared: __destruct must not call again
    }
}
