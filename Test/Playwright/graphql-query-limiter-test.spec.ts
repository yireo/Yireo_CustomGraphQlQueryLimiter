import {test, LUMA_THEME} from './lib/graphql-query-limiter';
import {defineGraphQlQueryLimiterTests} from './lib/graphql-query-limiter-tests';

test.describe('GraphQL query limiter (Luma)', function () {
    defineGraphQlQueryLimiterTests(LUMA_THEME);
});
