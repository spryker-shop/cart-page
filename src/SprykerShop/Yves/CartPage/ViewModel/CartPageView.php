<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\CartPage\ViewModel;

use Generated\Shared\Transfer\CartPageViewArgumentsTransfer;
use Generated\Shared\Transfer\QuoteTransfer;
use SprykerShop\Yves\CartPage\CartPageConfig;
use SprykerShop\Yves\CartPage\Dependency\Client\CartPageToCartClientInterface;
use SprykerShop\Yves\CartPage\Dependency\Client\CartPageToQuoteClientInterface;
use SprykerShop\Yves\CartPage\Model\CartItemReaderInterface;
use SprykerShop\Yves\CartPage\Plugin\Provider\AttributeVariantsProvider;

class CartPageView implements CartPageViewInterface
{
    /**
     * @var \SprykerShop\Yves\CartPage\CartPageConfig
     */
    protected $config;

    /**
     * @var \SprykerShop\Yves\CartPage\Dependency\Client\CartPageToCartClientInterface
     */
    protected $cartClient;

    /**
     * @var \SprykerShop\Yves\CartPage\Dependency\Client\CartPageToQuoteClientInterface
     */
    protected $quoteClient;

    /**
     * @var \SprykerShop\Yves\CartPage\Model\CartItemReaderInterface
     */
    protected $cartItemReader;

    /**
     * @var \SprykerShop\Yves\CartPage\Plugin\Provider\AttributeVariantsProvider
     */
    protected $attributesVariantsProvider;

    /**
     * @var \Generated\Shared\Transfer\QuoteTransfer|null
     */
    protected $quoteTransfer;

    /**
     * @var \Generated\Shared\Transfer\QuoteResponseTransfer|null
     */
    protected $quoteResponseTransfer;

    public function __construct(
        CartPageConfig $config,
        CartPageToCartClientInterface $cartClient,
        CartPageToQuoteClientInterface $quoteClient,
        CartItemReaderInterface $cartItemReader,
        AttributeVariantsProvider $attributesVariantsProvider
    ) {
        $this->config = $config;
        $this->cartClient = $cartClient;
        $this->quoteClient = $quoteClient;
        $this->cartItemReader = $cartItemReader;
        $this->attributesVariantsProvider = $attributesVariantsProvider;
    }

    /**
     * @param \Generated\Shared\Transfer\CartPageViewArgumentsTransfer $cartPageViewArgumentsTransfer
     *
     * @return array<string, mixed>
     */
    public function getViewData(CartPageViewArgumentsTransfer $cartPageViewArgumentsTransfer): array
    {
        if ($this->isQuoteValidationDeferred($cartPageViewArgumentsTransfer)) {
            $this->getAjaxQuote();
        }

        return [
            'cart' => $this->getQuote(),
            'cartItems' => $cartPageViewArgumentsTransfer->getWithItems() ? $this->getItems() : [],
            'attributes' => $this->getAttributes(
                $cartPageViewArgumentsTransfer->getLocaleOrFail(),
                $cartPageViewArgumentsTransfer->getSelectedAttributes(),
            ),
            'isQuoteEditable' => $this->isQuoteEditable(),
            'isQuoteLocked' => $this->isQuoteLocked(),
            'isQuoteValid' => $this->isQuoteValid(),
            'quoteValidationDueIn' => $this->getQuoteValidationDueIn($cartPageViewArgumentsTransfer),
            'quoteValidationDeferralHeader' => $this->config->getQuoteValidationDeferralHeader(),
        ];
    }

    /**
     * @param \Generated\Shared\Transfer\CartPageViewArgumentsTransfer $cartPageViewArgumentsTransfer
     *
     * @return array<string, mixed>
     */
    public function getAjaxCartItemsViewData(CartPageViewArgumentsTransfer $cartPageViewArgumentsTransfer): array
    {
        if (!$this->config->isQuoteValidationEnabledForAjaxCartItems() || $cartPageViewArgumentsTransfer->getIsQuoteValidationDeferred()) {
            $this->getAjaxQuote();
        }

        return $this->getViewData($cartPageViewArgumentsTransfer);
    }

    protected function isQuoteValidationDeferred(CartPageViewArgumentsTransfer $cartPageViewArgumentsTransfer): bool
    {
        return $cartPageViewArgumentsTransfer->getIsQuoteValidationDeferred()
            && $this->cartClient->getQuote()->getRevalidationTime() !== null;
    }

    protected function getAjaxQuote(): QuoteTransfer
    {
        if ($this->quoteTransfer !== null) {
            return $this->quoteTransfer;
        }

        $this->quoteTransfer = $this->cartClient->getQuote();

        return $this->quoteTransfer;
    }

    protected function getQuote(): QuoteTransfer
    {
        if ($this->quoteTransfer !== null) {
            return $this->quoteTransfer;
        }

        $this->quoteTransfer = $this->cartClient->getQuote();
        if ($this->isQuoteValidationRequired()) {
            $this->quoteResponseTransfer = $this->cartClient->validateQuote();
            $this->quoteTransfer = $this->quoteResponseTransfer->getQuoteTransferOrFail();

            if ($this->quoteResponseTransfer->getIsSuccessful()) {
                $this->quoteTransfer->setRevalidationTime(time());
            }

            return $this->quoteTransfer;
        }

        return $this->quoteTransfer;
    }

    protected function isQuoteValidationRequired(): bool
    {
        return $this->config->isQuoteValidationEnabled() &&
            $this->quoteTransfer->getItems()->count() > 0 &&
            $this->getSecondsUntilQuoteValidation() === 0;
    }

    protected function getSecondsUntilQuoteValidation(): int
    {
        $revalidationTime = $this->getAjaxQuote()->getRevalidationTime();

        if ($revalidationTime === null) {
            return 0;
        }

        return max(0, $revalidationTime + $this->config->getCartValidationCacheTTL() + 1 - time());
    }

    protected function getQuoteValidationDueIn(CartPageViewArgumentsTransfer $cartPageViewArgumentsTransfer): ?int
    {
        $quoteTransfer = $this->getQuote();

        if (
            $this->quoteResponseTransfer !== null
            || !$this->config->isQuoteValidationEnabled()
            || $cartPageViewArgumentsTransfer->getSelectedAttributes() !== []
            || $quoteTransfer->getItems()->count() === 0
        ) {
            return null;
        }

        return $this->getSecondsUntilQuoteValidation();
    }

    /**
     * @return array<\Generated\Shared\Transfer\ItemTransfer>
     */
    protected function getItems(): array
    {
        return $this->cartItemReader->getCartItems($this->getQuote());
    }

    protected function getAttributes(string $locale, array $selectedAttributes): array
    {
        return $this->attributesVariantsProvider->getItemsAttributes(
            $this->getQuote(),
            $locale,
            $selectedAttributes,
        );
    }

    protected function isQuoteEditable(): bool
    {
        return $this->quoteClient->isQuoteEditable($this->getQuote());
    }

    protected function isQuoteLocked(): bool
    {
        return $this->quoteClient->isQuoteLocked($this->getQuote());
    }

    protected function isQuoteValid(): bool
    {
        if (!$this->config->isQuoteValidationEnabled()) {
            return true;
        }

        if (!$this->config->isQuoteValidationEnabledForAjaxCartItems()) {
            return true;
        }

        if (!$this->quoteResponseTransfer) {
            return true;
        }

        return $this->quoteResponseTransfer->getIsSuccessfulOrFail();
    }
}
