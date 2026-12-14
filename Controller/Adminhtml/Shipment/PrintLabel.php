<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Controller\Adminhtml\Shipment;

use Exception;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\App\ResponseInterface;
use Magento\Shipping\Controller\Adminhtml\Order\ShipmentLoader;
use Magento\Shipping\Model\Shipping\LabelGenerator;
use Zend_Pdf;

class PrintLabel extends Action
{
    public const ADMIN_RESOURCE = 'Magento_Sales::shipment';

    /**
     * Shipment columns that may be downloaded, i.e. those linked from GlsShipping block.
     */
    private const ALLOWED_COLUMN_NAMES = [
        'gls_poland_preparing_box_ident',
        'gls_poland_preparing_box_customs_dec',
        'gls_poland_pickup_ident',
        'gls_poland_pickup_parcels_labels',
        'gls_poland_pickup_receipt',
        'gls_poland_pickup_consign_pods',
        'gls_poland_pickup_consign_customs_dec',
    ];

    private const FILE_NAME_MAX_LENGTH = 64;
    private const DEFAULT_FILE_NAME = 'label';

    /**
     * @var ShipmentLoader
     */
    protected ShipmentLoader $shipmentLoader;

    /** @var LabelGenerator */
    protected LabelGenerator $labelGenerator;

    /** @var FileFactory */
    protected FileFactory $_fileFactory;

    /**
     * Class Constructor
     *
     * @param ShipmentLoader $shipmentLoader
     * @param Context $context
     * @param LabelGenerator $labelGenerator
     * @param FileFactory $fileFactory
     */
    public function __construct(
        ShipmentLoader $shipmentLoader,
        Context $context,
        LabelGenerator $labelGenerator,
        FileFactory $fileFactory
    ) {
        $this->shipmentLoader = $shipmentLoader;
        $this->labelGenerator = $labelGenerator;
        $this->_fileFactory = $fileFactory;

        parent::__construct($context);
    }

    /**
     * Print label for one specific shipment
     *
     * @return ResponseInterface
     */
    public function execute(): ResponseInterface
    {
        $shipmentId = $this->getRequest()->getParam('shipment_id');
        $fileName = $this->getRequest()->getParam('file_name');
        $columnName = $this->getRequest()->getParam('column_name');

        if (empty($shipmentId) || empty($fileName) || empty($columnName)) {
            return $this->_redirect(
                'adminhtml/order_shipment/view',
                ['shipment_id' => $shipmentId]
            );
        }

        if (!in_array($columnName, self::ALLOWED_COLUMN_NAMES, true)) {
            $this->messageManager->addErrorMessage(__('The requested document is not available.'));

            return $this->_redirect(
                'adminhtml/order_shipment/view',
                ['shipment_id' => $shipmentId]
            );
        }

        // file_name[]=... arrives as an array: never cast it (warning / "Array"), use the default name.
        $fileName = $this->sanitizeFileName(is_string($fileName) ? $fileName : '');

        try {
            $this->shipmentLoader->setShipmentId($shipmentId);
            $shipment = $this->shipmentLoader->load();
            $labelContent = $shipment->getData($columnName);

            if ($labelContent) {
                if (stripos($labelContent, '%PDF-') !== false) {
                    $pdfContent = $labelContent;
                } else {
                    $pdf = new Zend_Pdf();
                    $page = $this->labelGenerator->createPdfPageFromImageString($labelContent);

                    if (!$page) {
                        $this->messageManager->addErrorMessage(
                            __(
                                'We don\'t recognize or support the file extension in this shipment: %1.',
                                $shipment->getIncrementId()
                            )
                        );
                    }

                    $pdf->pages[] = $page;
                    $pdfContent = $pdf->render();
                }

                return $this->_fileFactory->create(
                    $fileName . '(' . $shipment->getIncrementId() . ').pdf',
                    $pdfContent,
                    DirectoryList::VAR_DIR,
                    'application/pdf'
                );
            }
        } catch (Exception $e) {
            $this->messageManager->addErrorMessage(
                __('An error occurred while creating shipping label. Message: %1', $e->getMessage())
            );
        }

        return $this->_redirect(
            'adminhtml/order_shipment/view',
            ['shipment_id' => $shipmentId]
        );
    }

    /**
     * Keep only characters safe for a Content-Disposition file name.
     *
     * @param string $fileName
     * @return string
     */
    private function sanitizeFileName(string $fileName): string
    {
        $fileName = (string)preg_replace('/[^A-Za-z0-9_-]/', '', $fileName);
        $fileName = substr($fileName, 0, self::FILE_NAME_MAX_LENGTH);

        return $fileName !== '' ? $fileName : self::DEFAULT_FILE_NAME;
    }
}
