import register from 'ShopUi/app/registry';
export default register(
    'cart-quote-validation',
    () =>
        import(
            /* webpackMode: "lazy" */
            /* webpackChunkName: "cart-quote-validation" */
            './cart-quote-validation'
        ),
);
