<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Controller\Adminhtml\ParcelShop;

use GlsPoland\Shipping\Model\ApiHandler;
use GlsPoland\Shipping\Model\Checkout\Processor;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Session\Quote as AdminQuoteSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;

/**
 * Saves the chosen GLS parcel shop on the quote of the admin "Create New Order" session.
 */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Sales::create';
    public const PARCEL_SHOP_ID_PARAM = 'gls_poland_parcel_shop_id';

    /** @var ApiHandler */
    private ApiHandler $apiHandler;

    /** @var Processor */
    private Processor $checkoutProcessor;

    /** @var AdminQuoteSession */
    private AdminQuoteSession $quoteSession;

    /** @var JsonFactory */
    private JsonFactory $resultJsonFactory;

    /**
     * Class constructor.
     *
     * @param Context $context
     * @param ApiHandler $apiHandler
     * @param Processor $checkoutProcessor
     * @param AdminQuoteSession $quoteSession
     * @param JsonFactory $resultJsonFactory
     */
    public function __construct(
        Context $context,
        ApiHandler $apiHandler,
        Processor $checkoutProcessor,
        AdminQuoteSession $quoteSession,
        JsonFactory $resultJsonFactory
    ) {
        parent::__construct($context);

        $this->apiHandler = $apiHandler;
        $this->checkoutProcessor = $checkoutProcessor;
        $this->quoteSession = $quoteSession;
        $this->resultJsonFactory = $resultJsonFactory;
    }

    /**
     * Execute Json request.
     *
     * The quote always comes from the admin order-create session, never from a request parameter.
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();
        $parcelShopId = (string)$this->getRequest()->getParam(self::PARCEL_SHOP_ID_PARAM);

        try {
            $quote = $this->quoteSession->getQuote();

            if ($parcelShopId === '' || !$quote->getId()) {
                return $result->setData(['status' => 0]);
            }

            $parcelShop = $this->apiHandler->getParcelShopSearchByID($parcelShopId);

            if ($parcelShop === null) {
                return $result->setData(['status' => 0]);
            }

            $this->checkoutProcessor->setParcelShop($parcelShop, $quote);

            return $result->setData(['status' => 1]);
        } catch (LocalizedException $e) {
            return $result->setData(
                [
                    'status' => 0,
                    'error' => __('Unable to save the selected parcel shop.')
                ]
            );
        }
    }
}
