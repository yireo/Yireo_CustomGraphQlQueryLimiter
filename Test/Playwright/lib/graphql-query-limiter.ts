import {test, expect, Page} from '@playwright/test';

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export const QUERY_DEPTH_PATH = 'graphql_query_limiter/settings/query_depth';
export const QUERY_COMPLEXITY_PATH = 'graphql_query_limiter/settings/query_complexity';

export const ADMIN_USER = {
    username: 'graphql_query_limiter_admin',
    password: process.env.GRAPHQL_QUERY_LIMITER_ADMIN_PASSWORD || 'P@ssw0rd1234x',
    email: 'graphql_query_limiter_admin@example.com',
    firstname: 'GraphQL',
    lastname: 'Limiter',
    resources: [
        'Magento_Backend::admin',
        'Magento_Backend::stores',
        'Magento_Backend::stores_settings',
        'Magento_Config::config',
        'Yireo_CustomGraphQlQueryLimiter::config',
    ],
};

export type GraphQlResult = {data?: Record<string, any>; errors?: {message: string}[]};

export type LimiterSettings = {depth: number | ''; complexity: number | ''};

export const DEFAULT_SETTINGS: LimiterSettings = {depth: 20, complexity: 300};

export const adminPath = (): string =>
    (process.env.ADMIN_PATH ?? process.env.MAGENTO_BACKEND_FRONTNAME ?? '').trim().replace(/^\/+|\/+$/g, '') || 'admin';

const token = () => process.env.TEST_TOKEN;

/**
 * Configure the limits and the theme via the Loki_FunctionalTests configure endpoint
 *
 * The endpoint resets the theme to Magento/luma when `theme` is missing, so the theme is passed with every call.
 */
export async function configureLimiter(page: Page, settings: LimiterSettings, theme: string, payload: Record<string, any> = {}) {
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {
            config: JSON.stringify({
                theme,
                config: {
                    [QUERY_DEPTH_PATH]: settings.depth,
                    [QUERY_COMPLEXITY_PATH]: settings.complexity,
                    'admin/security/use_form_key': 0,
                },
                ...payload,
            }),
        },
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    if (data.error) {
        throw new Error('Configure error: ' + data.error);
    }

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);
}

export async function openPage(page: Page, path: string = '/') {
    const response = await page.goto(path, {waitUntil: 'load'});
    expect(response, `Response of ${path}`).not.toBeNull();
    expect(response!.status()).toBe(200);
}

/**
 * Send a GraphQL query from within the page, like a storefront component would do
 */
export async function graphql(page: Page, query: string): Promise<GraphQlResult> {
    return page.evaluate(async (query) => {
        const response = await fetch('/graphql', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Store': 'default'},
            credentials: 'omit',
            body: JSON.stringify({query}),
        });

        return response.json();
    }, query);
}

/**
 * Record the GraphQL responses that the storefront itself sends while loading pages
 */
export function collectGraphQlResponses(page: Page): GraphQlResult[] {
    const results: GraphQlResult[] = [];
    page.on('response', async response => {
        if (!new URL(response.url()).pathname.startsWith('/graphql')) {
            return;
        }

        const result = await response.json().catch(() => null);
        if (result) {
            results.push(result);
        }
    });

    return results;
}

export function getErrorMessages(results: GraphQlResult[]): string[] {
    return results.flatMap(result => (result.errors ?? []).map(error => error.message));
}

export function expectError(result: GraphQlResult, message: string) {
    expect(result.errors?.[0]?.message, JSON.stringify(result)).toContain(message);
}

export function expectNoErrors(result: GraphQlResult) {
    expect(result.errors ?? [], JSON.stringify(result)).toEqual([]);
    expect(result.data, JSON.stringify(result)).toBeTruthy();
}

/**
 * A query with `levels` nested selection sets, independent of the catalog data
 */
export function getDeepQuery(levels: number): string {
    return '{ categoryList { ' + 'children { '.repeat(levels) + 'uid' + ' }'.repeat(levels) + ' } }';
}

/**
 * A query with a complexity of `fieldCount` at a depth of 1, without aliases (which are limited to 10 by Magento)
 */
export function getWideQuery(fieldCount: number): string {
    return '{ ' + '__typename '.repeat(fieldCount) + '}';
}

export const SHALLOW_QUERY = '{ storeConfig { store_code } }';

export async function loginAsAdmin(page: Page) {
    await page.goto('/' + adminPath() + '/');

    const usernameField = page.locator('#username');
    if (await usernameField.count() === 0) {
        return;
    }

    await usernameField.fill(ADMIN_USER.username);
    await page.locator('#login').fill(ADMIN_USER.password);
    await page.locator('.action-login').click();
    await expect(page.locator('#username'), 'Admin login failed').toHaveCount(0);
}

export {test, expect};
