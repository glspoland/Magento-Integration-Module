<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Test\Unit\Service\Soap;

use GlsPoland\Shipping\Config\Config;
use GlsPoland\Shipping\Helper\DateHelper;
use GlsPoland\Shipping\Model\ConsignFactory;
use GlsPoland\Shipping\Model\ConsignsIDsArrayFactory;
use GlsPoland\Shipping\Model\LabelsArrayFactory;
use GlsPoland\Shipping\Model\Log;
use GlsPoland\Shipping\Model\ParcelShopFactory;
use GlsPoland\Shipping\Model\PickupFactory;
use GlsPoland\Shipping\Model\PickupsIDsArrayFactory;
use GlsPoland\Shipping\Model\PodsArrayFactory;
use GlsPoland\Shipping\Model\ServiceBOOLFactory;
use GlsPoland\Shipping\Service\Soap\SoapClient;
use GlsPoland\Shipping\Service\Soap\SoapRequest;
use GlsPoland\Shipping\Service\Soap\SoapSession;
use Magento\Framework\Serialize\Serializer\Json as JsonSerializer;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SoapClient as PhpSoapClient;
use SoapFault;

class SoapRequestServicesGuaranteedTest extends TestCase
{
    /** @var SoapSession&MockObject */
    private SoapSession $soapSession;

    /** @var PhpSoapClient&MockObject */
    private PhpSoapClient $phpSoapClient;

    /** @var SoapRequest */
    private SoapRequest $soapRequest;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->soapSession = $this->createMock(SoapSession::class);
        $this->phpSoapClient = $this->createMock(PhpSoapClient::class);
        $soapClient = $this->createMock(SoapClient::class);
        $soapClient->method('getSoapClient')->willReturn($this->phpSoapClient);

        $this->soapRequest = new SoapRequest(
            $this->soapSession,
            $soapClient,
            $this->createMock(Log::class),
            $this->createMock(Config::class),
            $this->createMock(DateHelper::class),
            $this->createMock(JsonSerializer::class),
            $this->createMock(ConsignFactory::class),
            $this->createMock(ConsignsIDsArrayFactory::class),
            $this->createMock(LabelsArrayFactory::class),
            $this->createMock(PickupsIDsArrayFactory::class),
            $this->createMock(PickupFactory::class),
            $this->createMock(PodsArrayFactory::class),
            $this->createMock(ServiceBOOLFactory::class),
            $this->createMock(ParcelShopFactory::class)
        );
    }

    /**
     * @return void
     */
    public function testFailedLoginSkipsTheLookup(): void
    {
        $this->soapSession->method('getSoapSession')->willReturn(null);
        $this->phpSoapClient->expects($this->never())->method('__soapCall');

        $this->assertNull($this->soapRequest->getServicesGuaranteed('00-950'));
    }

    /**
     * @return void
     */
    public function testLookupUsesTheSessionAndHandlesFaults(): void
    {
        $this->soapSession->method('getSoapSession')->willReturn('session-1');
        $this->phpSoapClient->expects($this->once())
            ->method('__soapCall')
            ->with(
                'adeServices_GetGuaranteed',
                ['parameters' => ['session' => 'session-1', 'zipcode' => '00-950']]
            )
            ->willThrowException(new SoapFault('Server', 'timeout'));

        $this->assertNull($this->soapRequest->getServicesGuaranteed('00-950'));
    }
}
