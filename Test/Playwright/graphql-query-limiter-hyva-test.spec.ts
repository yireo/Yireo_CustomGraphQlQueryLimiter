import {test, HYVA_THEME} from './lib/graphql-query-limiter';
import {defineGraphQlQueryLimiterTests} from './lib/graphql-query-limiter-tests';

test.describe('GraphQL query limiter (Hyva)', function () {
    defineGraphQlQueryLimiterTests(HYVA_THEME);
});
