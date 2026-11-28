<?php declare(strict_types=1);

namespace Yireo\CustomGraphQlQueryLimiter\Test\Unit\Plugin;

use GraphQL\Language\Parser;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\DisableIntrospection;
use GraphQL\Validator\Rules\QueryComplexity;
use GraphQL\Validator\Rules\QueryDepth;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\QueryComplexityLimiter;
use Magento\Framework\GraphQl\Query\QueryParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\CustomGraphQlQueryLimiter\Config\Config;
use Yireo\CustomGraphQlQueryLimiter\Plugin\QueryComplexityLimiterPlugin;

class QueryComplexityLimiterPluginTest extends TestCase
{
    private DisableIntrospection $disableIntrospection;

    protected function setUp(): void
    {
        $this->disableIntrospection = new DisableIntrospection(DisableIntrospection::ENABLED);
        DocumentValidator::addRule(new QueryDepth(20));
        DocumentValidator::addRule(new QueryComplexity(1000));
        DocumentValidator::addRule($this->disableIntrospection);
    }

    protected function tearDown(): void
    {
        DocumentValidator::removeRule(new QueryDepth(0));
        DocumentValidator::removeRule(new QueryComplexity(0));
        DocumentValidator::removeRule($this->disableIntrospection);
    }

    public function testConfiguredValuesReplaceCoreRules(): void
    {
        $this->getPlugin(7, 50)->afterExecute($this->createMock(QueryComplexityLimiter::class), null);

        $this->assertSame(7, $this->getRule(QueryDepth::class)->getMaxQueryDepth());
        $this->assertSame(50, $this->getRule(QueryComplexity::class)->getMaxQueryComplexity());
    }

    public function testMissingValuesKeepCoreRules(): void
    {
        $this->getPlugin(null, null)->afterExecute($this->createMock(QueryComplexityLimiter::class), null);

        $this->assertSame(20, $this->getRule(QueryDepth::class)->getMaxQueryDepth());
        $this->assertSame(1000, $this->getRule(QueryComplexity::class)->getMaxQueryComplexity());
    }

    public function testOnlyConfiguredQueryDepthReplacesCoreRule(): void
    {
        $this->getPlugin(7, null)->afterExecute($this->createMock(QueryComplexityLimiter::class), null);

        $this->assertSame(7, $this->getRule(QueryDepth::class)->getMaxQueryDepth());
        $this->assertSame(1000, $this->getRule(QueryComplexity::class)->getMaxQueryComplexity());
    }

    public function testOnlyConfiguredQueryComplexityReplacesCoreRule(): void
    {
        $this->getPlugin(null, 50)->afterExecute($this->createMock(QueryComplexityLimiter::class), null);

        $this->assertSame(20, $this->getRule(QueryDepth::class)->getMaxQueryDepth());
        $this->assertSame(50, $this->getRule(QueryComplexity::class)->getMaxQueryComplexity());
    }

    public function testOtherCoreRulesAreKept(): void
    {
        $this->getPlugin(7, 50)->afterExecute($this->createMock(QueryComplexityLimiter::class), null);

        $this->assertSame($this->disableIntrospection, $this->getRule(DisableIntrospection::class));
    }

    public function testResultIsReturnedUnchanged(): void
    {
        $result = new \stdClass();
        $this->assertSame(
            $result,
            $this->getPlugin(7, 50)->afterExecute($this->createMock(QueryComplexityLimiter::class), $result)
        );
    }

    public function testFieldCountIsValidatedByCoreWithoutConfiguredQueryComplexity(): void
    {
        $proceeded = false;
        $this->getPlugin(null, null)->aroundValidateFieldCount(
            $this->createMock(QueryComplexityLimiter::class),
            function () use (&$proceeded) {
                $proceeded = true;
            },
            $this->getQuery(500)
        );

        $this->assertTrue($proceeded);
    }

    #[DataProvider('getAllowedFieldCounts')]
    public function testFieldCountWithinConfiguredQueryComplexityIsAllowed(int $fieldCount, bool $parsed): void
    {
        $query = $this->getQuery($fieldCount);
        $this->getPlugin(null, 10)->aroundValidateFieldCount(
            $this->createMock(QueryComplexityLimiter::class),
            fn () => $this->fail('Core validation with the Magento default should be skipped'),
            $parsed ? Parser::parse($query) : $query
        );

        $this->addToAssertionCount(1);
    }

    public static function getAllowedFieldCounts(): array
    {
        return [
            'string below limit' => [5, false],
            'string at limit' => [10, false],
            'document below limit' => [5, true],
            'document at limit' => [10, true],
        ];
    }

    #[DataProvider('getParsedOptions')]
    public function testFieldCountAboveConfiguredQueryComplexityIsDenied(bool $parsed): void
    {
        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage('Max query complexity should be 10 but got 15.');

        $query = $this->getQuery(15);
        $this->getPlugin(null, 10)->aroundValidateFieldCount(
            $this->createMock(QueryComplexityLimiter::class),
            fn () => $this->fail('Core validation with the Magento default should be skipped'),
            $parsed ? Parser::parse($query) : $query
        );
    }

    public static function getParsedOptions(): array
    {
        return [
            'string' => [false],
            'document' => [true],
        ];
    }

    public function testEmptyQueryIsAllowed(): void
    {
        $this->getPlugin(null, 10)->aroundValidateFieldCount(
            $this->createMock(QueryComplexityLimiter::class),
            fn () => $this->fail('Core validation with the Magento default should be skipped'),
            ''
        );

        $this->addToAssertionCount(1);
    }

    private function getQuery(int $fieldCount): string
    {
        $fields = [];
        for ($i = 0; $i < $fieldCount; $i++) {
            $fields[] = 'field' . $i . ': __typename';
        }

        return '{ ' . implode(' ', $fields) . ' }';
    }

    private function getPlugin(?int $queryDepth, ?int $queryComplexity): QueryComplexityLimiterPlugin
    {
        $config = $this->createMock(Config::class);
        $config->method('getQueryDepth')->willReturn($queryDepth);
        $config->method('getQueryComplexity')->willReturn($queryComplexity);

        $queryParser = $this->createMock(QueryParser::class);
        $queryParser->method('parse')->willReturnCallback(fn (string $query) => Parser::parse($query));

        return new QueryComplexityLimiterPlugin($config, $queryParser);
    }

    /**
     * @template T of object
     * @param class-string<T> $className
     * @return T
     */
    private function getRule(string $className): object
    {
        $rule = DocumentValidator::getRule($className);
        $this->assertInstanceOf($className, $rule);
        return $rule;
    }
}
