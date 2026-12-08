<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\CartPage\Cache;

use Symfony\Component\HttpFoundation\RequestStack;

class MainRequestCache implements MainRequestCacheInterface
{
    public function __construct(protected RequestStack $requestStack)
    {
    }

    public function getOrCreate(string $key, callable $createValue): mixed
    {
        $request = $this->requestStack->getMainRequest();

        if ($request === null) {
            return $createValue();
        }

        if (!$request->attributes->has($key)) {
            $request->attributes->set($key, $createValue());
        }

        return $request->attributes->get($key);
    }
}
