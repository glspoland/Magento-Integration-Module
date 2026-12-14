<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Controller\ParcelShop;

use GlsPoland\Shipping\Model\ApiHandler;
use GlsPoland\Shipping\Model\Checkout\Processor;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface as CartRepository;

class Save extends Action
{
    public const PARCEL_SHOP_ID_COLUMN_NAME = 'gls_poland_parcel_shop_id';
    public const SCOPE = 'scope';
    public const SCOPE_FRONTEND = 'frontend';
    /**
     * @deprecated The storefront must not load quotes by id; the admin flow has its own controller.
     * @see \GlsPoland\Shipping\Controller\Adminhtml\ParcelShop\Save
     */
    public const QUOTE_ID = 'quote_id';
    public const ADMIN_RESOURCE = 'GlsPoland_Shipping::gls_courier';

    /** @var ApiHandler */
    protected ApiHandler $apiHandler;

    /** @var Processor */
    protected Processor $checkoutProcessor;

    /** @var CheckoutSession */
    protected CheckoutSession $checkoutSession;

    /** @var RequestInterface */
    protected RequestInterface $request;

    /** @var JsonFactory */
    protected JsonFactory $resultJsonFactory;

    /**
     * @var CartRepository
     * @deprecated The storefront must not load quotes by id; kept for constructor compatibility.
     * @see \GlsPoland\Shipping\Controller\Adminhtml\ParcelShop\Save
     */
    protected CartRepository $quoteResourceModel;

    /**
     * Class constructor.
     *
     * @param CartRepository $quoteResourceModel
     * @param CheckoutSession $checkoutSession
     * @param ApiHandler $apiHandler
     * @param RequestInterface $request
     * @param Processor $checkoutProcessor
     * @param JsonFactory $resultJsonFactory
     * @param Context $context
     */
    public function __construct(
        CartRepository $quoteResourceModel,
        CheckoutSession $checkoutSession,
        ApiHandler $apiHandler,
        RequestInterface $request,
        Processor $checkoutProcessor,
        JsonFactory $resultJsonFactory,
        Context $context
    ) {
        parent::__construct($context);

        $this->quoteResourceModel = $quoteResourceModel;
        $this->checkoutSession = $checkoutSession;
        $this->apiHandler = $apiHandler;
        $this->request = $request;
        $this->checkoutProcessor = $checkoutProcessor;
        $this->resultJsonFactory = $resultJsonFactory;
    }

    /**
     * Execute Json request.
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            $parcelShopId = (string)$this->request->getParam(self::PARCEL_SHOP_ID_COLUMN_NAME);
            $scope = (string)$this->request->getParam(self::SCOPE);

            // Storefront only ever updates the visitor's own checkout-session quote. The admin order-create
            // flow uses Controller\Adminhtml\ParcelShop\Save; any quote_id sent here is ignored.
            if ($parcelShopId === '' || $scope !== self::SCOPE_FRONTEND) {
                return $result->setData(['status' => 0]);
            }

            $parcelShop = $this->apiHandler->getParcelShopSearchByID($parcelShopId);

            if ($parcelShop !== null) {
                $this->checkoutProcessor->setParcelShop($parcelShop, $this->checkoutSession->getQuote());

                return $result->setData(['status' => 1]);
            }
        } catch (LocalizedException|NoSuchEntityException $e) {
            return $result->setData(
                [
                    'status' => 0,
                    'error' => __('Unable to save the selected parcel shop.')
                ]
            );
        }

        return $result->setData(['status' => 0]);
    }

    /**
     * Check Permission.
     *
     * @return bool
     */
    protected function _isAllowed(): bool
    {
        return true;
    }
}
