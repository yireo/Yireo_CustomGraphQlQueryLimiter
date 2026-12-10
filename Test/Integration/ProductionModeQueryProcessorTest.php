<?php declare(strict_types=1);

namespace Yireo\CustomGraphQlQueryLimiter\Test\Integration;

use Magento\Framework\GraphQl\Exception\ExceptionFormatter;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\QueryProcessor;
use Magento\Framework\GraphQl\Schema\SchemaGeneratorInterface;
use Yireo\IntegrationTestHelper\Test\Integration\AbstractTestCase;

/**
 * Magento only applies its query limits outside of developer mode, which is simulated here
 */
class ProductionModeQueryProcessorTest extends AbstractTestCase
{
    /**
     * @magentoAppArea graphql
     * @magentoConfigFixture graphql_query_limiter/settings/query_depth 3
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_depth 3
     * @magentoConfigFixture graphql_query_limiter/settings/query_complexity 1000
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_complexity 1000
     */
    public function testIfQueryIsDeniedWhenQueryDepthIsTooMuch()
    {
        $result = $this->process(file_get_contents(__DIR__ . '/fixtures/deep_query.graphql'));
        $this->assertErrorMessage('Max query depth should be 3 but got', $result);
    }

    /**
     * @magentoAppArea graphql
     * @magentoConfigFixture graphql_query_limiter/settings/query_depth 1000
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_depth 1000
     * @magentoConfigFixture graphql_query_limiter/settings/query_complexity 10
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_complexity 10
     */
    public function testIfQueryIsDeniedWhenQueryComplexityIsTooMuch()
    {
        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage('Max query complexity should be 10 but got');
        $this->process(file_get_contents(__DIR__ . '/fixtures/complex_query.graphql'));
    }

    /**
     * @magentoAppArea graphql
     * @magentoConfigFixture graphql_query_limiter/settings/query_depth 0
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_depth 0
     * @magentoConfigFixture graphql_query_limiter/settings/query_complexity 2000
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_complexity 2000
     */
    public function testIfQueryIsAllowedWhenQueryComplexityIsRaisedAboveMagentoDefault()
    {
        $result = $this->process($this->getWideQuery(1200));
        $this->assertArrayNotHasKey('errors', $result, json_encode($result));
        $this->assertSame('Query', $result['data']['__typename']);
    }

    /**
     * @magentoAppArea graphql
     * @magentoConfigFixture graphql_query_limiter/settings/query_depth 0
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_depth 0
     * @magentoConfigFixture graphql_query_limiter/settings/query_complexity 0
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_complexity 0
     */
    public function testIfMagentoDefaultIsUsedWhenQueryComplexityIsZero()
    {
        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessageMatches('/^Max query complexity should be (300|1000) but got 1200/');
        $this->process($this->getWideQuery(1200));
    }

    private function process(string $query): array
    {
        $exceptionFormatter = $this->createMock(ExceptionFormatter::class);
        $exceptionFormatter->method('shouldShowDetail')->willReturn(false);

        $queryProcessor = $this->objectManager->create(QueryProcessor::class, [
            'exceptionFormatter' => $exceptionFormatter,
        ]);

        $schema = $this->objectManager->get(SchemaGeneratorInterface::class)->generate();
        return $queryProcessor->process($schema, $query);
    }

    private function getWideQuery(int $fieldCount): string
    {
        return '{ ' . str_repeat('__typename ', $fieldCount) . '}';
    }

    private function assertErrorMessage(string $errorString, array $result)
    {
        $this->assertNotEmpty($result['errors'] ?? [], json_encode($result));
        $this->assertStringContainsString($errorString, $result['errors'][0]['message']);
    }
}
