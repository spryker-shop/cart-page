<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\CartPage;

use Spryker\Yves\Kernel\AbstractBundleConfig;

class CartPageConfig extends AbstractBundleConfig
{
    /**
     * @var string|null
     */
    protected const CART_BLOCK_MINI_CART_VIEW_TEMPLATE_PATH = null;

    /**
     * @var bool
     */
    protected const IS_QUOTE_VALIDATION_ENABLED_FOR_AJAX_CART_ITEMS = true;

    protected const string QUOTE_VALIDATION_DEFERRAL_HEADER = 'X-Quote-Validation-Deferred';

    /**
     * @api
     *
     * @return bool
     */
    public function isQuoteValidationEnabled(): bool
    {
        return true;
    }

    /**
     * Specification:
     * - Enables performing the quote validation for getting cart items via AJAX.
     *
     * @api
     *
     * @return bool
     */
    public function isQuoteValidationEnabledForAjaxCartItems(): bool
    {
        return static::IS_QUOTE_VALIDATION_ENABLED_FOR_AJAX_CART_ITEMS;
    }

    /**
     * Specification:
     * - Returns the name of the request header the `cart-quote-validation` molecule adds to the cart page requests.
     * - An async cart action answer defers the quote validation only for a request that carries this header.
     * - The `cart-quote-validation` molecule validates the quote in a background request once the validation is due and the shopper is idle.
     * - A cart page without that molecule sends no header, so its actions validate the quote as before.
     * - The full cart page load still validates the quote when the validation is due.
     *
     * @api
     */
    public function getQuoteValidationDeferralHeader(): string
    {
        return static::QUOTE_VALIDATION_DEFERRAL_HEADER;
    }

    /**
     * Specification:
     * - Returns the template path for the cart block mini cart view.
     *
     * @api
     *
     * @return string|null
     */
    public function getCartBlockMiniCartViewTemplatePath(): ?string
    {
        return static::CART_BLOCK_MINI_CART_VIEW_TEMPLATE_PATH;
    }

    /**
     * Specification:
     * - Returns the cache lifetime for cart validation operations in seconds.
     *
     * @api
     *
     * @return int
     */
    public function getCartValidationCacheTTL(): int
    {
        return 0;
    }
}
