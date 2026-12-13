<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Test\Unit\Controller;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Session as BackendSession;
use Magento\Backend\Helper\Data as BackendHelper;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Message\ManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Builds a Backend Action Context whose request, response and message manager can be inspected.
 * Every other collaborator is an automatic PHPUnit stub.
 */
trait BackendContextMockTrait
{
    /** @var HttpRequest&MockObject */
    protected HttpRequest $request;

    /** @var HttpResponse&MockObject */
    protected HttpResponse $response;

    /** @var ManagerInterface&MockObject */
    protected ManagerInterface $messageManager;

    /**
     * Create the context mock.
     *
     * @param array<string, mixed> $params Request parameters
     * @return Context&MockObject
     */
    protected function createBackendContext(array $params): Context
    {
        $this->request = $this->createMock(HttpRequest::class);
        $this->request->method('getParam')->willReturnCallback(
            static fn (string $key, $default = null) => $params[$key] ?? $default
        );

        $this->response = $this->createMock(HttpResponse::class);
        $this->response->method('setRedirect')->willReturnSelf();

        $this->messageManager = $this->createMock(ManagerInterface::class);

        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($this->request);
        $context->method('getResponse')->willReturn($this->response);
        $context->method('getMessageManager')->willReturn($this->messageManager);
        // No native return types, so these must be stubbed explicitly (used by _redirect()).
        $context->method('getSession')->willReturn($this->createMock(BackendSession::class));
        $context->method('getActionFlag')->willReturn($this->createMock(ActionFlag::class));
        $context->method('getHelper')->willReturn($this->createMock(BackendHelper::class));

        return $context;
    }
}
