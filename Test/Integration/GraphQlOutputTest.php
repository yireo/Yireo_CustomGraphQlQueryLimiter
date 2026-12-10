<?php declare(strict_types=1);

namespace Yireo\CustomGraphQlQueryLimiter\Test\Integration;

use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Yireo\IntegrationTestHelper\Test\Integration\GraphQlTestCase;

class GraphQlOutputTest extends GraphQlTestCase
{
    /**
     * @return void
     * @magentoAppArea graphql
     */
    public function testIfQueryWorksAsUsualWhenConfigurationIsNotThere()
    {
        $queryData = $this->getGraphQlQueryData('query { __schema { types { kind }} }');
        $this->assertGraphQlDataHasData('__schema.types', $queryData);
    }

    /**
     * @return void
     * @magentoAppArea graphql
     * @magentoConfigFixture graphql_query_limiter/settings/query_depth 0
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_depth 0
     * @magentoConfigFixture graphql_query_limiter/settings/query_complexity 1000
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_complexity 1000
     */
    public function testIfQueryWorksAsUsualWhenQueryDepthIsEmpty()
    {
        $queryData = $this->getGraphQlQueryData('query { __schema { types { kind }} }');
        $this->assertGraphQlDataHasData('__schema.types', $queryData);
    }

    /**
     * @return void
     * @magentoAppArea graphql
     * @magentoConfigFixture graphql_query_limiter/settings/query_depth 1000
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_depth 1000
     * @magentoConfigFixture graphql_query_limiter/settings/query_complexity 10
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_complexity 10
     */
    public function testIfQueryIsDeniedWhenQueryComplexityIsTooMuch()
    {
        $this->assertStoreConfigValueEquals(1000, 'graphql_query_limiter/settings/query_depth');
        $this->assertStoreConfigValueEquals(10, 'graphql_query_limiter/settings/query_complexity');

        $graphQlQueryFile = file_get_contents(__DIR__ . '/fixtures/complex_query.graphql');
        $queryData = $this->getGraphQlQueryData($graphQlQueryFile);
        $this->assertGraphQlDataHasError('Max query complexity should be 10 but got', $queryData);
    }

    /**
     * @return void
     * @magentoAppArea graphql
     * @magentoDataFixture Magento/CatalogSearch/_files/full_reindex.php
     * @magentoConfigFixture graphql_query_limiter/settings/query_depth 1000
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_depth 1000
     * @magentoConfigFixture graphql_query_limiter/settings/query_complexity 100
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_complexity 100
     */
    public function testIfQueryIsAllowedWhenQueryComplexityIsAllowed()
    {
        $this->assertStoreConfigValueEquals(1000, 'graphql_query_limiter/settings/query_depth');
        $this->assertStoreConfigValueEquals(100, 'graphql_query_limiter/settings/query_complexity');

        $graphQlQueryFile = file_get_contents(__DIR__ . '/fixtures/complex_query.graphql');
        $queryData = $this->getGraphQlQueryData($graphQlQueryFile);
        $this->assertGraphQlDataHasData('products.page_info', $queryData);
    }

    /**
     * @return void
     * @magentoAppArea graphql
     * @magentoConfigFixture graphql_query_limiter/settings/query_depth 3
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_depth 3
     * @magentoConfigFixture graphql_query_limiter/settings/query_complexity 1000
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_complexity 1000
     */
    public function testIfQueryIsDeniedWhenQueryDepthIsTooMuch()
    {
        $this->assertStoreConfigValueEquals(3, 'graphql_query_limiter/settings/query_depth');
        $this->assertStoreConfigValueEquals(1000, 'graphql_query_limiter/settings/query_complexity');

        $graphQlQueryFile = file_get_contents(__DIR__ . '/fixtures/deep_query.graphql');
        $queryData = $this->getGraphQlQueryData($graphQlQueryFile);
        $this->assertGraphQlDataHasError('Max query depth should be 3 but got', $queryData);
    }

    /**
     * @return void
     * @magentoAppArea graphql
     * @magentoConfigFixture graphql_query_limiter/settings/query_depth 0
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_depth 0
     * @magentoConfigFixture graphql_query_limiter/settings/query_complexity 0
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_complexity 0
     */
    public function testIfMagentoDefaultIsUsedWhenQueryDepthIsZero()
    {
        $graphQlQueryFile = file_get_contents(__DIR__ . '/fixtures/very_deep_query.graphql');
        $queryData = $this->getGraphQlQueryData($graphQlQueryFile);
        $this->assertGraphQlDataHasError('Max query depth should be 20 but got', $queryData);
    }

    /**
     * @return void
     * @magentoAppArea graphql
     */
    public function testIfMagentoDefaultIsUsedWhenQueryDepthIsEmpty()
    {
        $scopeConfig = Bootstrap::getObjectManager()->get(MutableScopeConfigInterface::class);
        $paths = ['graphql_query_limiter/settings/query_depth', 'graphql_query_limiter/settings/query_complexity'];
        $originalValues = [];
        foreach ($paths as $path) {
            $originalValues[$path] = $scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE);
            $scopeConfig->setValue($path, '');
            $scopeConfig->setValue($path, '', ScopeInterface::SCOPE_STORE);
        }

        try {
            $graphQlQueryFile = file_get_contents(__DIR__ . '/fixtures/very_deep_query.graphql');
            $queryData = $this->getGraphQlQueryData($graphQlQueryFile);
            $this->assertGraphQlDataHasError('Max query depth should be 20 but got', $queryData);
        } finally {
            foreach ($originalValues as $path => $originalValue) {
                $scopeConfig->setValue($path, $originalValue);
                $scopeConfig->setValue($path, $originalValue, ScopeInterface::SCOPE_STORE);
            }
        }
    }

    /**
     * @return void
     * @magentoAppArea graphql
     * @magentoConfigFixture graphql_query_limiter/settings/query_depth -1
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_depth -1
     * @magentoConfigFixture graphql_query_limiter/settings/query_complexity -1
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_complexity -1
     */
    public function testIfQueryWorksWhenValuesAreNegative()
    {
        $queryData = $this->getGraphQlQueryData('query { __schema { types { kind }} }');
        $this->assertGraphQlDataHasData('__schema.types', $queryData);
    }

    /**
     * @return void
     * @magentoAppArea graphql
     * @magentoConfigFixture graphql_query_limiter/settings/query_depth 0
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_depth 0
     * @magentoConfigFixture graphql_query_limiter/settings/query_complexity 2000
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_complexity 2000
     */
    public function testIfQueryIsAllowedWhenQueryComplexityIsRaisedAboveMagentoDefault()
    {
        $queryData = $this->getGraphQlQueryData($this->getWideQuery(1200));
        $this->assertArrayNotHasKey('errors', $queryData, json_encode($queryData));
        $this->assertGraphQlDataHasData('__typename', $queryData);
    }

    /**
     * @return void
     * @magentoAppArea graphql
     * @magentoConfigFixture graphql_query_limiter/settings/query_depth 0
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_depth 0
     * @magentoConfigFixture graphql_query_limiter/settings/query_complexity 0
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_complexity 0
     */
    public function testIfMagentoDefaultIsUsedWhenQueryComplexityIsZero()
    {
        $queryData = $this->getGraphQlQueryData($this->getWideQuery(1200));
        $this->assertArrayHasKey('errors', $queryData, json_encode($queryData));
        $this->assertMatchesRegularExpression(
            '/^Max query complexity should be (300|1000) but got 1200/',
            $queryData['errors'][0]['message']
        );
    }

    /**
     * @return void
     * @magentoAppArea graphql
     * @magentoConfigFixture graphql_query_limiter/settings/query_depth 1000
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_depth 1000
     * @magentoConfigFixture graphql_query_limiter/settings/query_complexity 1000
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_complexity 1000
     */
    public function testIfQueryIsAllowedWhenQueryDepthIsRaisedAboveMagentoDefault()
    {
        $graphQlQueryFile = file_get_contents(__DIR__ . '/fixtures/very_deep_query.graphql');
        $queryData = $this->getGraphQlQueryData($graphQlQueryFile);
        foreach ($queryData['errors'] ?? [] as $error) {
            $this->assertStringNotContainsString('Max query depth', $error['message']);
        }

        $this->assertArrayHasKey('categoryList', $queryData['data'] ?? [], json_encode($queryData));
    }

    private function getWideQuery(int $fieldCount): string
    {
        return '{ ' . str_repeat('__typename ', $fieldCount) . '}';
    }
}
