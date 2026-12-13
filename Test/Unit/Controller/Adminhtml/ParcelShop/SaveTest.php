<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Test\Unit\Controller\Adminhtml\ParcelShop;

use GlsPoland\Shipping\Controller\Adminhtml\ParcelShop\Save;
use GlsPoland\Shipping\Model\ApiHandler;
use GlsPoland\Shipping\Model\Checkout\Processor;
use GlsPoland\Shipping\Model\ParcelShop;
use GlsPoland\Shipping\Test\Unit\Controller\BackendContextMockTrait;
use Magento\Backend\App\Action;
use Magento\Backend\Model\Session\Quote as AdminQuoteSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SaveTest extends TestCase
{
    use BackendContextMockTrait;

    /** @var ApiHandler&MockObject */
    private ApiHandler $apiHandler;

    /** @var Processor&MockObject */
    private Processor $processor;

    /** @var AdminQuoteSession&MockObject */
    private AdminQuoteSession $quoteSession;

    /** @var array<string, mixed>|null */
    private ?array $jsonData = null;

    /**
     * Build the controller for the given request parameters.
     *
     * @param array<string, mixed> $params
     * @return Save
     */
    private function createController(array $params): Save
    {
        $this->apiHandler = $this->createMock(ApiHandler::class);
        $this->processor = $this->createMock(Processor::class);
        $this->quoteSession = $this->createMock(AdminQuoteSession::class);

        $json = $this->createMock(Json::class);
        $json->method('setData')->willReturnCallback(function (array $data) use ($json) {
            $this->jsonData = $data;

            return $json;
        });
        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        return new Save(
            $this->createBackendContext($params),
            $this->apiHandler,
            $this->processor,
            $this->quoteSession,
            $jsonFactory
        );
    }

    /**
     * Create a quote mock with the given id.
     *
     * @param int|null $id
     * @return Quote&MockObject
     */
    private function createQuote(?int $id): Quote
    {
        $quote = $this->createMock(Quote::class);
        $quote->method('getId')->willReturn($id);

        return $quote;
    }

    /**
     * @return void
     */
    public function testIsAclProtectedPostOnlyAdminAction(): void
    {
        $this->assertTrue(is_subclass_of(Save::class, Action::class));
        $this->assertTrue(is_subclass_of(Save::class, HttpPostActionInterface::class));
        $this->assertSame('Magento_Sales::create', Save::ADMIN_RESOURCE);
    }

    /**
     * @return void
     */
    public function testUsesAdminSessionQuoteAndIgnoresQuoteIdParam(): void
    {
        $controller = $this->createController(['gls_poland_parcel_shop_id' => 'PL123', 'quote_id' => 999]);
        $sessionQuote = $this->createQuote(42);
        $parcelShop = $this->createMock(ParcelShop::class);

        $this->quoteSession->method('getQuote')->willReturn($sessionQuote);
        $this->apiHandler->method('getParcelShopSearchByID')->with('PL123')->willReturn($parcelShop);
        $this->processor->expects($this->once())->method('setParcelShop')->with($parcelShop, $sessionQuote);

        $controller->execute();

        $this->assertSame(['status' => 1], $this->jsonData);
    }

    /**
     * @return void
     */
    public function testNoOrderCreateQuoteInSession(): void
    {
        $controller = $this->createController(['gls_poland_parcel_shop_id' => 'PL123']);
        $this->quoteSession->method('getQuote')->willReturn($this->createQuote(null));

        $this->apiHandler->expects($this->never())->method('getParcelShopSearchByID');
        $this->processor->expects($this->never())->method('setParcelShop');

        $controller->execute();

        $this->assertSame(['status' => 0], $this->jsonData);
    }

    /**
     * @return void
     */
    public function testUnknownParcelShopIsNotSaved(): void
    {
        $controller = $this->createController(['gls_poland_parcel_shop_id' => 'PL404']);
        $this->quoteSession->method('getQuote')->willReturn($this->createQuote(42));
        $this->apiHandler->method('getParcelShopSearchByID')->willReturn(null);

        $this->processor->expects($this->never())->method('setParcelShop');

        $controller->execute();

        $this->assertSame(['status' => 0], $this->jsonData);
    }

    /**
     * @return void
     */
    public function testExceptionMessageIsNotReturned(): void
    {
        $controller = $this->createController(['gls_poland_parcel_shop_id' => 'PL123']);
        $this->quoteSession->method('getQuote')->willReturn($this->createQuote(42));
        $this->apiHandler->method('getParcelShopSearchByID')->willReturn($this->createMock(ParcelShop::class));
        $this->processor->method('setParcelShop')
            ->willThrowException(new LocalizedException(__('secret internal detail')));

        $controller->execute();

        $this->assertSame(0, $this->jsonData['status']);
        $this->assertSame('Unable to save the selected parcel shop.', (string)$this->jsonData['error']);
    }
}
