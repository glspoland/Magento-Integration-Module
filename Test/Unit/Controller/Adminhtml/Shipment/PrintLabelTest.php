<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Test\Unit\Controller\Adminhtml\Shipment;

use GlsPoland\Shipping\Controller\Adminhtml\Shipment\PrintLabel;
use GlsPoland\Shipping\Test\Unit\Controller\BackendContextMockTrait;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\App\ResponseInterface;
use Magento\Sales\Model\Order\Shipment;
use Magento\Shipping\Controller\Adminhtml\Order\ShipmentLoader;
use Magento\Shipping\Model\Shipping\LabelGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PrintLabelTest extends TestCase
{
    use BackendContextMockTrait;

    private const PDF = "%PDF-1.4\nfake";

    /** @var ShipmentLoader&MockObject */
    private ShipmentLoader $shipmentLoader;

    /** @var FileFactory&MockObject */
    private FileFactory $fileFactory;

    /**
     * Build the controller for the given request parameters.
     *
     * @param array<string, mixed> $params
     * @return PrintLabel
     */
    private function createController(array $params): PrintLabel
    {
        $this->shipmentLoader = $this->createMock(ShipmentLoader::class);
        $this->fileFactory = $this->createMock(FileFactory::class);

        return new PrintLabel(
            $this->shipmentLoader,
            $this->createBackendContext($params),
            $this->createMock(LabelGenerator::class),
            $this->fileFactory
        );
    }

    /**
     * Make the shipment loader return a shipment with the given label column.
     *
     * @param string $column
     * @return void
     */
    private function expectShipmentWithColumn(string $column): void
    {
        $shipment = $this->createMock(Shipment::class);
        $shipment->method('getData')->willReturnCallback(
            static fn ($key = '') => $key === $column ? self::PDF : null
        );
        $shipment->method('getIncrementId')->willReturn('000000042');
        $this->shipmentLoader->expects($this->once())->method('load')->willReturn($shipment);
    }

    /**
     * @return void
     */
    public function testAdminResourceIsShipment(): void
    {
        $this->assertSame('Magento_Sales::shipment', PrintLabel::ADMIN_RESOURCE);
    }

    /**
     * @return void
     */
    public function testAllowedColumnReturnsFileResponse(): void
    {
        $controller = $this->createController(
            ['shipment_id' => 7, 'file_name' => 'Pickup-Receipt', 'column_name' => 'gls_poland_pickup_receipt']
        );
        $this->expectShipmentWithColumn('gls_poland_pickup_receipt');
        $fileResponse = $this->createMock(ResponseInterface::class);

        $this->fileFactory->expects($this->once())
            ->method('create')
            ->with('Pickup-Receipt(000000042).pdf', self::PDF, DirectoryList::VAR_DIR, 'application/pdf')
            ->willReturn($fileResponse);

        $this->assertSame($fileResponse, $controller->execute());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function disallowedColumnProvider(): array
    {
        return [
            'customer note' => ['customer_note'],
            'increment id' => ['increment_id'],
            'shipping label (not linked)' => ['shipping_label'],
            'gls prefix lookalike' => ['gls_poland_preparing_box_id'],
        ];
    }

    /**
     * @dataProvider disallowedColumnProvider
     * @param string $column
     * @return void
     */
    public function testDisallowedColumnIsRejectedBeforeLoadingShipment(string $column): void
    {
        $controller = $this->createController(
            ['shipment_id' => 7, 'file_name' => 'x', 'column_name' => $column]
        );

        $this->shipmentLoader->expects($this->never())->method('load');
        $this->fileFactory->expects($this->never())->method('create');
        $this->messageManager->expects($this->once())->method('addErrorMessage');
        $this->response->expects($this->once())->method('setRedirect');

        $this->assertSame($this->response, $controller->execute());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function maliciousFileNameProvider(): array
    {
        return [
            'path traversal' => ['../../etc/passwd', 'etcpasswd'],
            'header injection' => ["evil\"\r\nSet-Cookie: a=b", 'evilSet-Cookieab'],
            'nothing usable' => ['../..//', 'label'],
            'too long' => [str_repeat('a', 200), str_repeat('a', 64)],
        ];
    }

    /**
     * file_name[]=x must not be cast to string ("Array" + warning, an exception in developer mode).
     *
     * @return void
     */
    public function testArrayFileNameFallsBackToDefaultName(): void
    {
        $controller = $this->createController(
            ['shipment_id' => 7, 'file_name' => ['x'], 'column_name' => 'gls_poland_pickup_ident']
        );
        $this->expectShipmentWithColumn('gls_poland_pickup_ident');

        $this->fileFactory->expects($this->once())
            ->method('create')
            ->with('label(000000042).pdf')
            ->willReturn($this->createMock(ResponseInterface::class));

        $controller->execute();
    }

    /**
     * @dataProvider maliciousFileNameProvider
     * @param string $fileName
     * @param string $expectedBaseName
     * @return void
     */
    public function testFileNameIsSanitised(string $fileName, string $expectedBaseName): void
    {
        $controller = $this->createController(
            ['shipment_id' => 7, 'file_name' => $fileName, 'column_name' => 'gls_poland_pickup_ident']
        );
        $this->expectShipmentWithColumn('gls_poland_pickup_ident');

        $this->fileFactory->expects($this->once())
            ->method('create')
            ->with($expectedBaseName . '(000000042).pdf')
            ->willReturn($this->createMock(ResponseInterface::class));

        $controller->execute();
    }
}
