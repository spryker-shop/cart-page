<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\CartPage\Widget;

use Generated\Shared\Transfer\ItemTransfer;
use Spryker\Yves\Kernel\Widget\AbstractWidget;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;

/**
 * @method \SprykerShop\Yves\CartPage\CartPageFactory getFactory()
 */
class CartChangeQuantityFormWidget extends AbstractWidget
{
    /**
     * @var string
     */
    protected const PARAMETER_CART_CHANGE_QUANTITY_FORM = 'cartChangeQuantityForm';

    /**
     * @var string
     */
    protected const PARAMETER_CART_ITEM = 'cartItem';

    /**
     * @var string
     */
    protected const PARAMETER_READ_ONLY = 'readOnly';

    /**
     * @var string
     */
    protected const PARAMETER_NUMBER_FORMAT_CONFIG = 'numberFormatConfig';

    protected const string REQUEST_ATTRIBUTE_CART_CHANGE_QUANTITY_FORM = '_cart_page_cart_change_quantity_form';

    protected const string REQUEST_ATTRIBUTE_NUMBER_FORMAT_CONFIG = '_cart_page_number_format_config_%s';

    public function __construct(ItemTransfer $itemTransfer, bool $readOnly)
    {
        $this->addCartChangeQuantityFormParameter();
        $this->addCartItemParameter($itemTransfer);
        $this->addReadOnlyParameter($readOnly);
        $this->addNumberFormatConfigParameter();
    }

    public static function getName(): string
    {
        return 'CartChangeQuantityFormWidget';
    }

    public static function getTemplate(): string
    {
        return '@CartPage/views/cart-change-quantity-form/cart-change-quantity-form.twig';
    }

    protected function createCartChangeQuantityFormView(): FormView
    {
        return $this->getCartChangeQuantityForm()->createView();
    }

    protected function addCartChangeQuantityFormParameter(): void
    {
        $this->addParameter(static::PARAMETER_CART_CHANGE_QUANTITY_FORM, $this->createCartChangeQuantityFormView());
    }

    protected function getCartChangeQuantityForm(): FormInterface
    {
        return $this->getFactory()->createMainRequestCache()->getOrCreate(
            static::REQUEST_ATTRIBUTE_CART_CHANGE_QUANTITY_FORM,
            fn (): FormInterface => $this->getFactory()->createCartPageFormFactory()->getCartChangeQuantityForm(),
        );
    }

    protected function addCartItemParameter(ItemTransfer $itemTransfer): void
    {
        $this->addParameter(static::PARAMETER_CART_ITEM, $itemTransfer);
    }

    protected function addReadOnlyParameter(bool $readOnly): void
    {
        $this->addParameter(static::PARAMETER_READ_ONLY, $readOnly);
    }

    protected function addNumberFormatConfigParameter(): void
    {
        $this->addParameter(static::PARAMETER_NUMBER_FORMAT_CONFIG, $this->getNumberFormatConfig($this->getFactory()->getLocale()));
    }

    /**
     * @return array<string, mixed>
     */
    protected function getNumberFormatConfig(string $localeName): array
    {
        return $this->getFactory()->createMainRequestCache()->getOrCreate(
            sprintf(static::REQUEST_ATTRIBUTE_NUMBER_FORMAT_CONFIG, $localeName),
            fn (): array => $this->getFactory()->getUtilNumberService()->getNumberFormatConfig($localeName)->toArray(),
        );
    }
}
