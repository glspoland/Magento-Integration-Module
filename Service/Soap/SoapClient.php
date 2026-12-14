<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Service\Soap;

use GlsPoland\Shipping\Config\Config;
use Magento\Framework\Webapi\Soap\ClientFactory;
use SoapClient as SoapMagentoClient;
use Throwable;

class SoapClient
{
    /**
     * TCP connect timeout (seconds) for every GLS call. Response read time (and the WSDL download) is
     * governed by default_socket_timeout, which latency-sensitive callers lower around their own calls.
     */
    public const CONNECTION_TIMEOUT = 5;

    /** @var SoapMagentoClient|null Built on first use, so instantiating this service never loads the WSDL */
    private ?SoapMagentoClient $soapClient = null;

    /** @var Throwable|null Why the default client could not be built; rethrown instead of loading the WSDL again */
    private ?Throwable $clientError = null;

    /** @var Config */
    private Config $config;

    /** @var ClientFactory */
    private ClientFactory $soapClientFactory;

    /**
     * SoapClient constructor.
     *
     * @param Config $config
     * @param ClientFactory $soapClientFactory
     */
    public function __construct(Config $config, ClientFactory $soapClientFactory)
    {
        $this->config = $config;
        $this->soapClientFactory = $soapClientFactory;
    }

    /**
     * Get soap client, building it (and loading the WSDL) on first use.
     *
     * A failed build is remembered for the rest of the request, so callers' error handling does not
     * trigger another WSDL download.
     *
     * @return SoapMagentoClient
     * @throws Throwable Usually a SoapFault when the WSDL cannot be loaded
     */
    public function getSoapClient(): SoapMagentoClient
    {
        if ($this->soapClient === null) {
            if ($this->clientError !== null) {
                throw $this->clientError;
            }

            try {
                return $this->configureClient();
            } catch (Throwable $e) {
                $this->clientError = $e;

                throw $e;
            }
        }

        return $this->soapClient;
    }

    /**
     * Set soap client.
     *
     * @param SoapMagentoClient $soapClient
     * @return void
     */
    public function setSoapClient(SoapMagentoClient $soapClient): void
    {
        $this->soapClient = $soapClient;
    }

    /**
     * Configure Magento SOAP client.
     *
     * @param string|null $wsdl
     * @return SoapMagentoClient
     */
    public function configureClient(?string $wsdl = null): SoapMagentoClient
    {
        $options = [
            'trace' => 1,
            'connection_timeout' => self::CONNECTION_TIMEOUT,
        ];
        $soapClient = $this->soapClientFactory->create(
            $wsdl ?? $this->config->getWsdl(),
            $options
        );
        $this->setSoapClient($soapClient);

        return $soapClient;
    }
}
