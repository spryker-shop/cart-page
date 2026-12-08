<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShopTest\Yves\CartPage\Controller;

use Codeception\Test\Unit;
use Generated\Shared\Transfer\CartPageViewArgumentsTransfer;
use Generated\Shared\Transfer\CompanyUserTransfer;
use Generated\Shared\Transfer\CustomerTransfer;
use Generated\Shared\Transfer\ItemTransfer;
use Generated\Shared\Transfer\QuoteTransfer;
use Spryker\Yves\Kernel\View\View;
use SprykerShop\Yves\CartPage\CartPageConfig;
use SprykerShop\Yves\CartPage\CartPageFactory;
use SprykerShop\Yves\CartPage\Controller\CartAsyncController;
use SprykerShop\Yves\CartPage\Dependency\Client\CartPageToCartClientInterface;
use SprykerShop\Yves\CartPage\Dependency\Client\CartPageToZedRequestClientInterface;
use SprykerShop\Yves\CartPage\Form\FormFactory;
use SprykerShop\Yves\CartPage\Plugin\Provider\AttributeVariantsProvider;
use SprykerShop\Yves\CartPage\ViewModel\CartPageViewInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;

/**
 * @group SprykerShopTest
 * @group Yves
 * @group CartPage
 * @group Controller
 * @group CartAsyncControllerTest
 */
class CartAsyncControllerTest extends Unit
{
    protected const string SKU = 'sku-1';

    protected const string GROUP_KEY = 'group-key-1';

    protected const int QUANTITY = 3;

    protected const string TEMPLATE_PATH = '@CartPage/views/cart-async/cart-async.twig';

    protected const string DEFERRAL_HEADER = 'X-Quote-Validation-Deferred';

    protected const string MESSAGE_PERMISSION_FAILED = 'global.permission.failed';

    protected const string MESSAGE_FORM_CSRF_VALIDATION_ERROR = 'form.csrf.error.text';

    protected const string MESSAGE_ITEM_ATTRIBUTES_NEEDED = 'cart.item_attributes_needed';

    protected const string VIEW_DATA_KEY_IS_QUOTE_VALIDATION_ANSWER = 'isQuoteValidationAnswer';

    protected const string FIELD_QUANTITY_TO_NORMALIZE = 'quantity';

    public function testGivenAValidFormWhenAnItemIsRemovedThenTheItemLeavesTheCartAndTheCartViewIsReturned(): void
    {
        // Arrange
        $cartClientMock = $this->createCartClientMock();
        $cartClientMock->expects($this->once())->method('removeItem')->with(static::SKU, static::GROUP_KEY);
        $controller = $this->createController($cartClientMock, $this->createFormFactoryMock($this->createFormMock(true)));

        // Act
        $response = $controller->removeAction($this->createRequest(), static::SKU);

        // Assert
        $this->assertCartViewResponse($response);
    }

    public function testGivenAnInvalidFormWhenAnItemIsRemovedThenTheCartIsKeptAndTheCsrfErrorIsReturned(): void
    {
        // Arrange
        $cartClientMock = $this->createCartClientMock();
        $cartClientMock->expects($this->never())->method('removeItem');
        $controller = $this->createController($cartClientMock, $this->createFormFactoryMock($this->createFormMock(false)));

        // Act
        $response = $controller->removeAction($this->createRequest(), static::SKU);

        // Assert
        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame([['error', static::MESSAGE_FORM_CSRF_VALIDATION_ERROR]], $controller->messages);
    }

    public function testGivenAValidFormWhenTheQuantityIsChangedThenTheCartClientChangesItAndTheCartViewIsReturned(): void
    {
        // Arrange
        $cartClientMock = $this->createCartClientMock();
        $cartClientMock->expects($this->once())->method('changeItemQuantity')->with(static::SKU, static::GROUP_KEY, static::QUANTITY);
        $controller = $this->createController($cartClientMock, $this->createFormFactoryMock(null, $this->createFormMock(true)));

        // Act
        $response = $controller->changeQuantityAction($this->createRequest(), static::SKU);

        // Assert
        $this->assertCartViewResponse($response);
    }

    public function testGivenAnInvalidFormWhenTheQuantityIsChangedThenTheQuantityIsKeptAndTheCsrfErrorIsReturned(): void
    {
        // Arrange
        $cartClientMock = $this->createCartClientMock();
        $cartClientMock->expects($this->never())->method('changeItemQuantity');
        $controller = $this->createController($cartClientMock, $this->createFormFactoryMock(null, $this->createFormMock(false)));

        // Act
        $response = $controller->changeQuantityAction($this->createRequest(), static::SKU);

        // Assert
        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame([['error', static::MESSAGE_FORM_CSRF_VALIDATION_ERROR]], $controller->messages);
    }

    public function testGivenACartWhenAnItemIsQuickAddedThenTheItemIsAddedWithItsQuantityAndTheCartViewIsReturned(): void
    {
        // Arrange
        $cartClientMock = $this->createCartClientMock();
        $cartClientMock->expects($this->once())->method('addItem')->with($this->callback(
            fn (ItemTransfer $itemTransfer): bool => $itemTransfer->getSku() === static::SKU
                && $itemTransfer->getQuantity() === static::QUANTITY
                && in_array(static::FIELD_QUANTITY_TO_NORMALIZE, $itemTransfer->getNormalizableFields(), true),
        ));
        $controller = $this->createController($cartClientMock);

        // Act
        $response = $controller->quickAddAction($this->createRequest());

        // Assert
        $this->assertCartViewResponse($response);
    }

    public function testGivenACompanyUserWithoutThePermissionWhenAnItemIsQuickAddedThenNothingIsAddedAndThePermissionErrorIsReturned(): void
    {
        // Arrange
        $quoteTransfer = (new QuoteTransfer())->setCustomer(
            (new CustomerTransfer())->setCompanyUserTransfer(new CompanyUserTransfer()),
        );
        $cartClientMock = $this->createCartClientMock($quoteTransfer);
        $cartClientMock->expects($this->never())->method('addItem');
        $controller = $this->createController($cartClientMock);
        $controller->isPermitted = false;

        // Act
        $response = $controller->quickAddAction($this->createRequest());

        // Assert
        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame([['error', static::MESSAGE_PERMISSION_FAILED]], $controller->messages);
    }

    public function testGivenAnItemThatCanBeReplacedWhenTheItemIsUpdatedThenTheCartViewIsReturnedWithoutAskingForAttributes(): void
    {
        // Arrange
        $controller = $this->createController($this->createCartClientMock(), null, $this->createAttributeProviderMock(true));

        // Act
        $response = $controller->updateAction($this->createRequest(), static::SKU);

        // Assert
        $this->assertCartViewResponse($response);
        $this->assertSame([], $controller->messages);
    }

    public function testGivenAnItemThatNeedsAttributesWhenTheItemIsUpdatedThenTheCartViewIsReturnedWithTheAttributesNeededMessage(): void
    {
        // Arrange
        $controller = $this->createController($this->createCartClientMock(), null, $this->createAttributeProviderMock(false));

        // Act
        $response = $controller->updateAction($this->createRequest(), static::SKU);

        // Assert
        $this->assertCartViewResponse($response);
        $this->assertSame([['info', static::MESSAGE_ITEM_ATTRIBUTES_NEEDED]], $controller->messages);
    }

    public function testGivenARequestThatDefersTheQuoteValidationWhenTheCartViewIsRequestedThenTheViewIsToldNotToValidateTheQuote(): void
    {
        // Arrange
        $cartPageViewMock = $this->createCartPageViewMock();
        $controller = $this->createController($this->createCartClientMock(), null, null, $cartPageViewMock, [static::DEFERRAL_HEADER => '1']);

        // Act
        $controller->viewAction($this->createRequest());

        // Assert
        $this->assertTrue($cartPageViewMock->viewArgumentsTransfer->getIsQuoteValidationDeferred());
    }

    public function testGivenARequestThatDoesNotDeferTheQuoteValidationWhenTheCartViewIsRequestedThenTheViewValidatesTheQuote(): void
    {
        // Arrange
        $cartPageViewMock = $this->createCartPageViewMock();
        $controller = $this->createController($this->createCartClientMock(), null, null, $cartPageViewMock);

        // Act
        $controller->viewAction($this->createRequest());

        // Assert
        $this->assertFalse($cartPageViewMock->viewArgumentsTransfer->getIsQuoteValidationDeferred());
    }

    public function testGivenACartWhenTheQuoteIsValidatedInTheBackgroundThenTheAnswerIsMarkedAsAQuoteValidationAnswerAndTheMessagesAreCollected(): void
    {
        // Arrange
        $zedRequestClientMock = $this->createZedRequestClientMock();
        $zedRequestClientMock->expects($this->once())->method('addResponseMessagesToMessenger');
        $controller = $this->createController($this->createCartClientMock(), null, null, null, [], $zedRequestClientMock);

        // Act
        $response = $controller->validateAction();

        // Assert
        $this->assertInstanceOf(View::class, $response);
        $this->assertSame(static::TEMPLATE_PATH, $response->getTemplate());
        $this->assertTrue($response->getData()[static::VIEW_DATA_KEY_IS_QUOTE_VALIDATION_ANSWER]);
    }

    protected function assertCartViewResponse(mixed $response): void
    {
        $this->assertInstanceOf(View::class, $response);
        $this->assertSame(static::TEMPLATE_PATH, $response->getTemplate());
        $this->assertArrayNotHasKey(static::VIEW_DATA_KEY_IS_QUOTE_VALIDATION_ANSWER, $response->getData());
    }

    protected function createRequest(): Request
    {
        return new Request([], [
            'sku' => static::SKU,
            'quantity' => static::QUANTITY,
            'groupKey' => static::GROUP_KEY,
        ]);
    }

    protected function createCartClientMock(?QuoteTransfer $quoteTransfer = null): CartPageToCartClientInterface
    {
        $cartClientMock = $this->createMock(CartPageToCartClientInterface::class);
        $cartClientMock->method('getQuote')->willReturn($quoteTransfer ?? new QuoteTransfer());

        return $cartClientMock;
    }

    protected function createZedRequestClientMock(): CartPageToZedRequestClientInterface
    {
        $zedRequestClientMock = $this->createMock(CartPageToZedRequestClientInterface::class);
        $zedRequestClientMock->method('getLastResponseErrorMessages')->willReturn([]);
        $zedRequestClientMock->method('getLastResponseSuccessMessages')->willReturn([]);

        return $zedRequestClientMock;
    }

    protected function createFormMock(bool $isValid): FormInterface
    {
        $formMock = $this->createMock(FormInterface::class);
        $formMock->method('handleRequest')->willReturnSelf();
        $formMock->method('isSubmitted')->willReturn(true);
        $formMock->method('isValid')->willReturn($isValid);

        return $formMock;
    }

    protected function createFormFactoryMock(?FormInterface $removeForm = null, ?FormInterface $changeQuantityForm = null): FormFactory
    {
        $formFactoryMock = $this->createMock(FormFactory::class);
        $formFactoryMock->method('getRemoveForm')->willReturn($removeForm ?? $this->createFormMock(true));
        $formFactoryMock->method('getCartChangeQuantityForm')->willReturn($changeQuantityForm ?? $this->createFormMock(true));

        return $formFactoryMock;
    }

    protected function createAttributeProviderMock(bool $isItemReplaced): AttributeVariantsProvider
    {
        $attributeProviderMock = $this->createMock(AttributeVariantsProvider::class);
        $attributeProviderMock->method('tryToReplaceItem')->willReturn($isItemReplaced);
        $attributeProviderMock->method('formatUpdateActionResponse')->willReturn([]);

        return $attributeProviderMock;
    }

    protected function createCartPageViewMock(): CartPageViewInterface
    {
        return new class implements CartPageViewInterface
        {
            public ?CartPageViewArgumentsTransfer $viewArgumentsTransfer = null;

            public function getViewData(CartPageViewArgumentsTransfer $cartPageViewArgumentsTransfer): array
            {
                $this->viewArgumentsTransfer = $cartPageViewArgumentsTransfer;

                return [];
            }

            public function getAjaxCartItemsViewData(CartPageViewArgumentsTransfer $cartPageViewArgumentsTransfer): array
            {
                return [];
            }
        };
    }

    /**
     * @param array<string, string> $requestHeaders
     */
    protected function createController(
        CartPageToCartClientInterface $cartClientMock,
        ?FormFactory $formFactoryMock = null,
        ?AttributeVariantsProvider $attributeProviderMock = null,
        ?CartPageViewInterface $cartPageViewMock = null,
        array $requestHeaders = [],
        ?CartPageToZedRequestClientInterface $zedRequestClientMock = null
    ): CartAsyncController {
        $configMock = $this->createMock(CartPageConfig::class);
        $configMock->method('getQuoteValidationDeferralHeader')->willReturn(static::DEFERRAL_HEADER);

        $factoryMock = $this->createMock(CartPageFactory::class);
        $factoryMock->method('getCartClient')->willReturn($cartClientMock);
        $factoryMock->method('getZedRequestClient')->willReturn($zedRequestClientMock ?? $this->createZedRequestClientMock());
        $factoryMock->method('createCartPageFormFactory')->willReturn($formFactoryMock ?? $this->createFormFactoryMock());
        $factoryMock->method('createCartItemsAttributeProvider')->willReturn($attributeProviderMock ?? $this->createAttributeProviderMock(true));
        $factoryMock->method('createCartPageView')->willReturn($cartPageViewMock ?? $this->createCartPageViewMock());
        $factoryMock->method('getConfig')->willReturn($configMock);

        $request = new Request();
        $request->headers->add($requestHeaders);
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $twigMock = $this->createMock(Environment::class);
        $twigMock->method('render')->willReturn('');

        return new class ($factoryMock, $requestStack, $twigMock) extends CartAsyncController
        {
            /**
             * @var list<array{string, string}>
             */
            public array $messages = [];

            public bool $isPermitted = true;

            public function __construct(
                protected CartPageFactory $factoryMock,
                protected RequestStack $requestStackMock,
                protected Environment $twigMock
            ) {
            }

            protected function getFactory(): CartPageFactory
            {
                return $this->factoryMock;
            }

            protected function getRequestStack(): RequestStack
            {
                return $this->requestStackMock;
            }

            protected function getTwig(): Environment
            {
                return $this->twigMock;
            }

            protected function getLocale(): string
            {
                return 'en_US';
            }

            protected function can($permissionKey, $context = null): bool
            {
                return $this->isPermitted;
            }

            protected function addSuccessMessage(mixed $message): static
            {
                $this->messages[] = ['success', $message];

                return $this;
            }

            protected function addInfoMessage(mixed $message): static
            {
                $this->messages[] = ['info', $message];

                return $this;
            }

            protected function addErrorMessage(mixed $message): static
            {
                $this->messages[] = ['error', $message];

                return $this;
            }
        };
    }
}
