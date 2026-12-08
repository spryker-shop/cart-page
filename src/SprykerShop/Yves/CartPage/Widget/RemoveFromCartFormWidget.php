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
class RemoveFromCartFormWidget extends AbstractWidget
{
    protected const string REQUEST_ATTRIBUTE_REMOVE_FROM_CART_FORM = '_cart_page_remove_from_cart_form';

    public function __construct(ItemTransfer $cartItem, ?string $formNamePostfix = null)
    {
        $this->addParameter('removeFromCartForm', $this->createRemoveFromCartFormView());
        $this->addParameter('cartItem', $cartItem);
        $this->addParameter('formNamePostfix', $formNamePostfix);
    }

    public static function getName(): string
    {
        return 'RemoveFromCartFormWidget';
    }

    public static function getTemplate(): string
    {
        return '@CartPage/views/remove-from-cart-form/remove-from-cart-form.twig';
    }

    protected function createRemoveFromCartFormView(): FormView
    {
        return $this->getRemoveFromCartForm()->createView();
    }

    protected function getRemoveFromCartForm(): FormInterface
    {
        return $this->getFactory()->createMainRequestCache()->getOrCreate(
            static::REQUEST_ATTRIBUTE_REMOVE_FROM_CART_FORM,
            fn (): FormInterface => $this->getFactory()->createCartPageFormFactory()->getRemoveForm(),
        );
    }
}
