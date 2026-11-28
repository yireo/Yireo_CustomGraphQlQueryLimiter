import {
    test,
    expect,
    configureLimiter,
    openPage,
    graphql,
    collectGraphQlResponses,
    getErrorMessages,
    expectError,
    expectNoErrors,
    getDeepQuery,
    getWideQuery,
    SHALLOW_QUERY,
    DEFAULT_SETTINGS,
} from './graphql-query-limiter';

/**
 * Shared test cases for Luma and Hyva, so both themes are covered with the very same assertions
 */
export function defineGraphQlQueryLimiterTests(theme: string) {
    test.afterEach(async function ({page}) {
        await configureLimiter(page, DEFAULT_SETTINGS, theme);
    });

    test('loads storefront pages without hitting the default limits', async function ({page}) {
        await configureLimiter(page, DEFAULT_SETTINGS, theme);
        const results = collectGraphQlResponses(page);

        for (const path of ['/', '/catalogsearch/result/?q=a', '/checkout/cart/']) {
            await openPage(page, path);
        }

        expect(getErrorMessages(results).filter(message => message.startsWith('Max query'))).toEqual([]);
        expectNoErrors(await graphql(page, SHALLOW_QUERY));
    });

    test('denies a query that is deeper than the configured query depth', async function ({page}) {
        await configureLimiter(page, {depth: 3, complexity: 1000}, theme);
        await openPage(page);

        expectError(await graphql(page, getDeepQuery(10)), 'Max query depth should be 3 but got');
        expectNoErrors(await graphql(page, SHALLOW_QUERY));
    });

    test('denies a query that is more complex than the configured query complexity', async function ({page}) {
        await configureLimiter(page, {depth: 1000, complexity: 10}, theme);
        await openPage(page);

        expectError(await graphql(page, getWideQuery(15)), 'Max query complexity should be 10 but got 15');
        expectNoErrors(await graphql(page, getWideQuery(5)));
    });

    test('allows a query complexity above the Magento default', async function ({page}) {
        await configureLimiter(page, {depth: 1000, complexity: 2000}, theme);
        await openPage(page);

        const result = await graphql(page, getWideQuery(1200));
        expectNoErrors(result);
        expect(result.data?.__typename).toBe('Query');
    });

    test('allows a query depth above the Magento default', async function ({page}) {
        await configureLimiter(page, {depth: 1000, complexity: 1000}, theme);
        await openPage(page);

        const messages = getErrorMessages([await graphql(page, getDeepQuery(30))]);
        expect(messages.filter(message => message.startsWith('Max query depth'))).toEqual([]);
    });

    test('falls back to the Magento defaults when the limits are set to 0', async function ({page}) {
        await configureLimiter(page, {depth: 0, complexity: 0}, theme);
        await openPage(page);

        expectError(await graphql(page, getDeepQuery(30)), 'Max query depth should be 20 but got');
        const result = await graphql(page, getWideQuery(1200));
        expect(result.errors?.[0]?.message, JSON.stringify(result))
            .toMatch(/^Max query complexity should be (300|1000) but got 1200/);
    });
}
