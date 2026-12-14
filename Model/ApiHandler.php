<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Model;

use GlsPoland\Shipping\Config\Config;
use GlsPoland\Shipping\Helper\CarrierHelper;
use GlsPoland\Shipping\Helper\DateHelper;
use GlsPoland\Shipping\Service\Soap\SoapRequest;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\DataObject;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order\Shipment;
use stdClass;
use Throwable;

class ApiHandler
{
    /** Guaranteed services per postcode rarely change; cleared with the gls_poland cache tag. */
    public const SERVICES_GUARANTEED_CACHE_LIFETIME = 86400;

    /** After a failed lookup, GLS is not asked again for that postcode for this long (seconds). */
    public const SERVICES_GUARANTEED_FAILURE_CACHE_LIFETIME = 60;

    /** Read timeout (seconds) for the GLS calls made while collecting shipping rates. */
    public const RATE_REQUEST_TIMEOUT = 5;

    private const SERVICES_GUARANTEED_CACHE_PREFIX = 'gls_poland_services_guaranteed_';

    /** Cached in place of a result after a failed lookup (a real result is never an empty array). */
    private const SERVICES_GUARANTEED_FAILURE_MARKER = [];

    /** @var SoapRequest */
    private SoapRequest $soapRequest;

    /** @var Config */
    private Config $config;

    /** @var DateHelper */
    private DateHelper $dateHelper;

    /** @var CarrierHelper */
    private CarrierHelper $carrierHelper;

    /** @var Cache */
    private Cache $cache;

    /** @var ServiceBOOLFactory */
    private ServiceBOOLFactory $serviceBOOLFactory;

    /**
     * Controller constructor
     *
     * @param SoapRequest $soapRequest
     * @param Config $config
     * @param DateHelper $dateHelper
     * @param CarrierHelper $carrierHelper
     * @param Cache|null $cache
     * @param ServiceBOOLFactory|null $serviceBOOLFactory
     */
    public function __construct(
        SoapRequest $soapRequest,
        Config $config,
        DateHelper $dateHelper,
        CarrierHelper $carrierHelper,
        ?Cache $cache = null,
        ?ServiceBOOLFactory $serviceBOOLFactory = null
    ) {
        $this->soapRequest = $soapRequest;
        $this->config = $config;
        $this->dateHelper = $dateHelper;
        $this->carrierHelper = $carrierHelper;
        $this->cache = $cache ?? ObjectManager::getInstance()->get(Cache::class);
        $this->serviceBOOLFactory = $serviceBOOLFactory
            ?? ObjectManager::getInstance()->get(ServiceBOOLFactory::class);
    }

    /**
     * Create preparing box
     *
     * @param DataObject $request
     * @return DataObject
     */
    public function createPreparingBox(DataObject $request): DataObject
    {
        $consign = $this->createConsign($request);

        return $this->soapRequest->insertPreparingBox($consign);
    }

    /**
     * Get Preparing Box Consign Docs
     *
     * @param string $preparingBoxId
     * @return stdClass|null
     */
    public function getPreparingBoxConsignDocs(string $preparingBoxId): ?stdClass
    {
        return $this->soapRequest->getPreparingBoxConsignDocs(
            (int)$preparingBoxId,
            $this->config->getShippingLabelType()
        );
    }

    /**
     * Get Preparing Box Consign Customs Dec
     *
     * @param string $preparingBoxId
     * @return string|null
     */
    public function getPreparingBoxConsignCustomsDec(string $preparingBoxId): ?string
    {
        return $this->soapRequest->getPreparingBoxConsignCustomsDec((int)$preparingBoxId);
    }

    /**
     * Create Pickup
     *
     * @param ConsignsIDsArray $ids
     * @param string $shippingCode
     * @return int|null
     */
    public function createPickup(ConsignsIDsArray $ids, string $shippingCode): ?int
    {
        return $this->soapRequest->pickupCreate($ids, $this->config->getDefaultComment($shippingCode));
    }

    /**
     * Get Pickup Consign IDs
     *
     * @param int $id
     * @return ConsignsIDsArray|null
     */
    public function getPickupConsignIDs(int $id): ?ConsignsIDsArray
    {
        return $this->soapRequest->pickupGetConsignIDs($id);
    }

    /**
     * Get Pickup Receipt
     *
     * @param int $id
     * @return string|null
     */
    public function getPickupReceipt(int $id): ?string
    {
        return $this->soapRequest->pickupGetReceipt($id, 'with_barcodes');
    }

    /**
     * Get Pickup Labels
     *
     * @param int $id
     * @return string|null
     */
    public function getPickupLabels(int $id): ?string
    {
        return $this->soapRequest->pickupGetLabels($id, $this->config->getShippingLabelType());
    }

    /**
     * Get Pickup Ident
     *
     * @param int $id
     * @return string|null
     */
    public function getPickupIdent(int $id): ?string
    {
        return $this->soapRequest->pickupGetIdent($id);
    }

    /**
     * Get Pickup Consign Customs Dec
     *
     * @param int $id
     * @return string|null
     */
    public function getPickupConsignCustomsDec(int $id): ?string
    {
        return $this->soapRequest->pickupGetConsignCustomsDec($id);
    }

    /**
     * Get Pickup Consign PODs
     *
     * @param int $id
     * @return PodsArray|null
     */
    public function getPickupConsignPODs(int $id): ?PodsArray
    {
        return $this->soapRequest->pickupGetConsignPODs($id);
    }

    /**
     * Get Pickup Consign
     *
     * @param int $id
     * @return Consign|null
     */
    public function getPickupConsign(int $id): ?Consign
    {
        return $this->soapRequest->pickupGetConsign($id);
    }

    /**
     * Create consign
     *
     * @param DataObject $request
     * @return Consign
     */
    private function createConsign(DataObject $request): Consign
    {
        $orderShipment = $request->getOrderShipment();
        $packages = $request->getPackages();
        $order = $orderShipment->getOrder();
        $shippingData = $order->getShippingAddress();
        $serviceBOOL = $this->createServiceBOOL($request);
        $serviceAde = $this->createSrvAde($request);
        $serviceSDS = $this->createServiceSDS($order);

        $parcels = [];
        $shippingWeight = 0.0;

        foreach ($packages as $packageId => $package) {
            $packageWeight = $package['params']['weight']
                ? (float)$package['params']['weight']
                : (float)$this->config->getDefaultPackageWeight($order->getShippingMethod());

            $shippingWeight += $packageWeight;

            $parcels[] = new Parcel(
                (string)$packageId,
                $this->config->getDefaultReference($order->getShippingMethod())
                    ?? (string)$order->getEntityId(),
                $packageWeight,
                $serviceBOOL,
                $serviceAde
            );
        }

        $parcelsArray = new ParcelsArray($parcels);

        return new Consign(
            $shippingData?->getFirstname(),
            $shippingData?->getCountryId(),
            $shippingData?->getPostcode(),
            $shippingData?->getCity(),
            $shippingData?->getStreetLine(1)
            . ' ' . $shippingData?->getStreetLine(2)
            . ' ' . $shippingData?->getStreetLine(3)
            . ' ' . $shippingData?->getStreetLine(4),
            $shippingData?->getTelephone(),
            $shippingData?->getEmail()
                ?: $shippingData?->getFirstname() . ' ' . $shippingData?->getLastname(),
            $shippingData?->getMiddlename() ?: '',
            $shippingData?->getLastname() ?: '',
            $this->config->getDefaultReference($order->getShippingMethod()) ??$order->getEntityId(),
            $this->config->getDefaultComment($order->getShippingMethod()),
            count($packages),
            $shippingWeight,
            $this->dateHelper->getNextWorkDay(null, true),
            null,
            $this->config->getUseAlternativeSenderAddress() ? $this->config->getSenderAddress() : null,
            $serviceBOOL,
            null,
            null,
            null,
            null,
            $serviceSDS,
            $parcelsArray,
        );
    }

    /**
     * Create service BOOL
     *
     * @param DataObject $request
     * @return ServiceBOOL
     */
    private function createServiceBOOL(DataObject $request): ServiceBOOL
    {
        $orderShipment = $request->getOrderShipment();
        $order = $orderShipment->getOrder();
        $method = $order->getShippingMethod();

        return new ServiceBOOL(
            $this->carrierHelper->isShippingCod($order),
            $this->carrierHelper->isShippingCod($order) ? (float)$order->getGrandTotal() : 0.0,
            false,
            false,
            false,
            false,
            false,
            false,
            false,
            false,
            (bool)ShippingMethods::METHODS[$method]['s10'],
            (bool)ShippingMethods::METHODS[$method]['s12'],
            (bool)ShippingMethods::METHODS[$method]['sat'],
            false,
            false,
            (bool)ShippingMethods::METHODS[$method]['parcel'],
            false,
            0.0,
            '',
            false,
        );
    }

    /**
     * Create svr ADE
     *
     * @param DataObject $request
     * @return string
     */
    private function createSrvAde(DataObject $request): string
    {
        $orderShipment = $request->getOrderShipment();
        $order = $orderShipment->getOrder();
        $shippingMethod = $order->getShippingMethod();
        $ade = [];

        if ($this->carrierHelper->isShippingCod($order)) {
            $ade[] = 'COD ' . (float)$order->getGrandTotal() . $order->getOrderCurrencyCode();
        }

        if (ShippingMethods::METHODS[$shippingMethod]['s10']) {
            $ade[] = '10:00';
        }

        if (ShippingMethods::METHODS[$shippingMethod]['s12']) {
            $ade[] = '12:00';
        }

        if (ShippingMethods::METHODS[$shippingMethod]['sat']) {
            $ade[] = 'SAT';
        }

        if (ShippingMethods::METHODS[$shippingMethod]['parcel']) {
            $ade[] = 'SDS';
        }

        return implode(',', $ade);
    }

    /**
     * Create service SDS
     *
     * @param OrderInterface $order
     * @return ServiceSDS|null
     */
    private function createServiceSDS(OrderInterface $order): ?ServiceSDS
    {
        $shippingMethod = $order->getShippingMethod();

        if (isset(ShippingMethods::METHODS[$shippingMethod]) && ShippingMethods::METHODS[$shippingMethod]['parcel']) {
            $glsPolandParcelShopId = (string)$order->getData('gls_poland_parcel_shop_id');

            if ($glsPolandParcelShopId) {
                return new ServiceSDS($glsPolandParcelShopId);
            }
        }

        return null;
    }

    /**
     * Delete preparing box from GLS
     *
     * @param int $id
     * @return int|null
     */
    public function deletePreparingBox(int $id): ?int
    {
        return $this->soapRequest->getPreparingBoxDeleteConsign($id);
    }

    /**
     * Get Services Guaranteed
     *
     * Called on every rate request, so results are cached per postcode and the GLS round trip
     * (WSDL load if needed, login, lookup) runs with a short read timeout. A failed lookup (null) is
     * remembered briefly, so repeated rate requests during a GLS outage do not each wait for a timeout.
     * The cache is best effort: cache errors never fail the rate request.
     *
     * @param string $zipcode
     * @return ServiceBOOL|null
     */
    public function getServicesGuaranteed(string $zipcode): ?ServiceBOOL
    {
        $cacheId = $this->getServicesGuaranteedCacheId($zipcode);
        $cached = $this->loadServicesGuaranteedCache($cacheId);

        if ($cached === self::SERVICES_GUARANTEED_FAILURE_MARKER) {
            return null;
        }

        $serviceBOOL = $cached !== null ? $this->createServiceBOOLFromCache($cached) : null;

        if ($serviceBOOL !== null) {
            return $serviceBOOL;
        }

        // Sockets (and the WSDL download) take default_socket_timeout when they are opened. A connection
        // already opened earlier in the same PHP request keeps its own timeout; one opened here keeps
        // this timeout for the rest of the request (label calls normally run in other requests).
        $previousTimeout = ini_get('default_socket_timeout');
        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- scoped and restored below
        ini_set('default_socket_timeout', (string)self::RATE_REQUEST_TIMEOUT);

        try {
            $serviceBOOL = $this->soapRequest->getServicesGuaranteed($zipcode);
        } finally {
            if ($previousTimeout !== false) {
                // phpcs:ignore Magento2.Functions.DiscouragedFunction
                ini_set('default_socket_timeout', $previousTimeout);
            }
        }

        $this->saveServicesGuaranteedCache(
            $cacheId,
            $serviceBOOL !== null ? get_object_vars($serviceBOOL) : self::SERVICES_GUARANTEED_FAILURE_MARKER,
            $serviceBOOL !== null
                ? self::SERVICES_GUARANTEED_CACHE_LIFETIME
                : self::SERVICES_GUARANTEED_FAILURE_CACHE_LIFETIME
        );

        return $serviceBOOL;
    }

    /**
     * Load a cache entry; corrupt entries and cache backend errors count as a miss.
     *
     * @param string $cacheId
     * @return array|null
     */
    private function loadServicesGuaranteedCache(string $cacheId): ?array
    {
        try {
            return $this->cache->loadCache($cacheId, false);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Save a cache entry; a cache backend error must not fail the rate request.
     *
     * @param string $cacheId
     * @param array $data
     * @param int $lifetime
     * @return bool
     */
    private function saveServicesGuaranteedCache(string $cacheId, array $data, int $lifetime): bool
    {
        try {
            $this->cache->updateCache($data, $cacheId, $lifetime);

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Rebuild a ServiceBOOL from cached data; unreadable entries count as a miss.
     *
     * @param array $data
     * @return ServiceBOOL|null
     */
    private function createServiceBOOLFromCache(array $data): ?ServiceBOOL
    {
        try {
            return $this->serviceBOOLFactory->create($data);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Build the cache id: per environment (WSDL) and per postcode exactly as sent to GLS.
     *
     * @param string $zipcode
     * @return string
     */
    private function getServicesGuaranteedCacheId(string $zipcode): string
    {
        return self::SERVICES_GUARANTEED_CACHE_PREFIX
            . substr(sha1($this->config->getWsdl()), 0, 8) . '_'
            . sha1($zipcode);
    }

    /**
     * Get Service Max COD
     *
     * @return float|null
     */
    public function getServicesMaxCOD(): ?float
    {
        return $this->soapRequest->getServicesMaxCOD();
    }

    /**
     * Get Service Allowed
     *
     * @return ServiceBool|null
     */
    public function getServicesAllowed(): ?ServiceBool
    {
        return $this->soapRequest->getServicesAllowed();
    }

    /**
     * Get Services Countries SDS
     *
     * @return array|null
     */
    public function getServicesCountriesSDS(): ?array
    {
        return $this->soapRequest->getServicesCountriesSDS();
    }

    /**
     * Get Parcel Shop Search By ID
     *
     * @param string $id
     * @return ParcelShop|null
     */
    public function getParcelShopSearchByID(string $id): ?ParcelShop
    {
        return $this->soapRequest->getParcelShopSearchByID($id);
    }
}
