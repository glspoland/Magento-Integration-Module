<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Test\Unit\Controller\ParcelShop;

use GlsPoland\Shipping\Controller\ParcelShop\Save;
use GlsPoland\Shipping\Model\ApiHandler;
use GlsPoland\Shipping\Model\Checkout\Processor;
use GlsPoland\Shipping\Model\ParcelShop;
use GlsPoland\Shipping\Test\Unit\Controller\BackendContextMockTrait;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Storefront endpoint: reachable anonymously, so it must only ever touch the checkout-session quote.
 */
class SaveTest extends TestCase
{
    use BackendContextMockTrait;

    /** @var CartRepositoryInterface&MockObject */
    private CartRepositoryInterface $cartRepository;

    /** @var CheckoutSession&MockObject */
    private CheckoutSession $checkoutSession;

    /** @var ApiHandler&MockObject */
    private ApiHandler $apiHandler;

    /** @var Processor&MockObject */
    private Processor $processor;

    /** @var array<string, mixed>|null Data passed to the JSON result */
    private ?array $jsonData = null;

    /**
     * Build the controller for the given request parameters.
     *
     * @param array<string, mixed> $params
     * @return Save
     */
    private function createController(array $params): Save
    {
        $this->cartRepository = $this->createMock(CartRepositoryInterface::class);
        $this->checkoutSession = $this->createMock(CheckoutSession::class);
        $this->apiHandler = $this->createMock(ApiHandler::class);
        $this->processor = $this->createMock(Processor::class);

        $json = $this->createMock(Json::class);
        $json->method('setData')->willReturnCallback(function (array $data) use ($json) {
            $this->jsonData = $data;

            return $json;
        });
        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        $context = $this->createBackendContext($params);

        return new Save(
            $this->cartRepository,
            $this->checkoutSession,
            $this->apiHandler,
            $this->request,
            $this->processor,
            $jsonFactory,
            $context
        );
    }

    /**
     * @return void
     */
    public function testFrontendScopeSavesOnCheckoutSessionQuoteAndIgnoresQuoteId(): void
    {
        $controller = $this->createController(
            ['gls_poland_parcel_shop_id' => 'PL123', 'scope' => 'frontend', 'quote_id' => 999]
        );
        $parcelShop = $this->createMock(ParcelShop::class);
        $sessionQuote = $this->createMock(Quote::class);

        $this->apiHandler->method('getParcelShopSearchByID')->with('PL123')->willReturn($parcelShop);
        $this->checkoutSession->method('getQuote')->willReturn($sessionQuote);
        $this->cartRepository->expects($this->never())->method('get');
        $this->processor->expects($this->once())->method('setParcelShop')->with($parcelShop, $sessionQuote);

        $controller->execute();

        $this->assertSame(['status' => 1], $this->jsonData);
    }

    /**
     * @return void
     */
    public function testBackendScopeWithQuoteIdIsRejected(): void
    {
        $controller = $this->createController(
            ['gls_poland_parcel_shop_id' => 'PL123', 'scope' => 'backend', 'quote_id' => 1]
        );

        $this->cartRepository->expects($this->never())->method('get');
        $this->apiHandler->expects($this->never())->method('getParcelShopSearchByID');
        $this->processor->expects($this->never())->method('setParcelShop');

        $controller->execute();

        $this->assertSame(['status' => 0], $this->jsonData);
    }

    /**
     * @return array<string, array{0: LocalizedException}>
     */
    public static function exceptionProvider(): array
    {
        return [
            'localized' => [new LocalizedException(__('SQLSTATE[42S02] secret internal detail'))],
            'no such entity' => [new NoSuchEntityException(__('No such entity with cartId = 1234'))],
        ];
    }

    /**
     * @dataProvider exceptionProvider
     * @param LocalizedException $exception
     * @return void
     */
    public function testExceptionMessageIsNotReturned(LocalizedException $exception): void
    {
        $controller = $this->createController(['gls_poland_parcel_shop_id' => 'PL123', 'scope' => 'frontend']);
        $this->apiHandler->method('getParcelShopSearchByID')->willReturn($this->createMock(ParcelShop::class));
        $this->checkoutSession->method('getQuote')->willReturn($this->createMock(Quote::class));
        $this->processor->method('setParcelShop')->willThrowException($exception);

        $controller->execute();

        $this->assertSame(0, $this->jsonData['status']);
        $this->assertStringNotContainsString(
            $exception->getMessage(),
            (string)$this->jsonData['error']
        );
        $this->assertSame('Unable to save the selected parcel shop.', (string)$this->jsonData['error']);
    }
}
