import {Page} from '@playwright/test';
import {
    test,
    expect,
    configureLimiter,
    loginAsAdmin,
    adminPath,
    openPage,
    graphql,
    expectError,
    expectNoErrors,
    getDeepQuery,
    SHALLOW_QUERY,
    ADMIN_USER,
    DEFAULT_SETTINGS,
    LUMA_THEME,
} from './lib/graphql-query-limiter';

const SECTION_URL = () => `/${adminPath()}/admin/system_config/edit/section/graphql_query_limiter/`;
const DEPTH_FIELD = '#graphql_query_limiter_settings_query_depth';
const COMPLEXITY_FIELD = '#graphql_query_limiter_settings_query_complexity';

test.use({trace: 'off', video: 'off', screenshot: 'off'});

async function openSection(page: Page) {
    await page.goto(SECTION_URL());
    const field = page.locator(DEPTH_FIELD);
    if (!await field.isVisible()) {
        await page.locator('#graphql_query_limiter_settings-head').click();
    }

    await expect(field).toBeVisible();
}

async function saveSection(page: Page) {
    await page.locator('#save').click();
}

test.describe('GraphQL query limiter configuration', function () {
    test.beforeEach(async function ({page}) {
        await configureLimiter(page, DEFAULT_SETTINGS, LUMA_THEME, {adminUser: ADMIN_USER});
        await loginAsAdmin(page);
    });

    test.afterEach(async function ({page}) {
        await configureLimiter(page, DEFAULT_SETTINGS, LUMA_THEME);
    });

    test('shows the settings under the Yireo tab', async function ({page}) {
        await openSection(page);

        await expect(page.locator('.config-nav')).toContainText('Yireo CustomGraphQlQueryLimiter');
        await expect(page.locator(DEPTH_FIELD)).toHaveValue('20');
        await expect(page.locator(COMPLEXITY_FIELD)).toHaveValue('300');
        await expect(page.locator('#row_graphql_query_limiter_settings_query_depth'))
            .toContainText('Leave empty or set to 0 to use the Magento default.');
        await expect(page.locator('#row_graphql_query_limiter_settings_query_complexity'))
            .toContainText('Leave empty or set to 0 to use the Magento default.');
    });

    for (const value of ['-1', 'abc', '2.5']) {
        test(`does not save the invalid value "${value}"`, async function ({page}) {
            await openSection(page);
            await page.locator(DEPTH_FIELD).fill(value);
            await saveSection(page);

            await expect(page.locator(DEPTH_FIELD + '-error')).toBeVisible();
            await page.goto(SECTION_URL());
            await expect(page.locator(DEPTH_FIELD)).toHaveValue('20');
        });
    }

    test('saves valid values, which are then used by the GraphQL API', async function ({page}) {
        await openSection(page);
        await page.locator(DEPTH_FIELD).fill('3');
        await page.locator(COMPLEXITY_FIELD).fill('25');
        await saveSection(page);

        await expect(page.locator('.message-success')).toContainText('You saved the configuration.');
        await page.goto(SECTION_URL());
        await expect(page.locator(DEPTH_FIELD)).toHaveValue('3');
        await expect(page.locator(COMPLEXITY_FIELD)).toHaveValue('25');

        await openPage(page);
        expectError(await graphql(page, getDeepQuery(10)), 'Max query depth should be 3 but got');
        expectNoErrors(await graphql(page, SHALLOW_QUERY));
    });

    test('saves empty values, after which the Magento defaults are used', async function ({page}) {
        await openSection(page);
        await page.locator(DEPTH_FIELD).fill('');
        await page.locator(COMPLEXITY_FIELD).fill('');
        await saveSection(page);

        await expect(page.locator('.message-success')).toContainText('You saved the configuration.');
        await page.goto(SECTION_URL());
        await expect(page.locator(DEPTH_FIELD)).toHaveValue('');
        await expect(page.locator(COMPLEXITY_FIELD)).toHaveValue('');

        await openPage(page);
        expectError(await graphql(page, getDeepQuery(30)), 'Max query depth should be 20 but got');
    });
});
