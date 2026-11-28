<?php declare(strict_types=1);

namespace Yireo\CustomGraphQlQueryLimiter\Test\Unit\Plugin;

use GraphQL\Language\Parser;
use Magento\Framework\GraphQl\Exception\ExceptionFormatter;
use Magento\Framework\GraphQl\Query\QueryComplexityLimiter;
use Magento\Framework\GraphQl\Query\QueryProcessor;
use Magento\Framework\GraphQl\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\CustomGraphQlQueryLimiter\Plugin\QueryProcessorPlugin;

class QueryProcessorPluginTest extends TestCase
{
    public function testLimiterIsExecutedInDeveloperMode(): void
    {
        $queryComplexityLimiter = $this->createMock(QueryComplexityLimiter::class);
        $queryComplexityLimiter->expects($this->once())->method('execute');

        $this->process($queryComplexityLimiter, true, '{ __typename }');
    }

    public function testLimiterIsNotExecutedOutsideDeveloperMode(): void
    {
        $queryComplexityLimiter = $this->createMock(QueryComplexityLimiter::class);
        $queryComplexityLimiter->expects($this->never())->method('execute');

        $this->process($queryComplexityLimiter, false, '{ __typename }');
    }

    #[DataProvider('getSources')]
    public function testArgumentsAreLeftUntouched(bool $developerMode, bool $parsed): void
    {
        $source = $parsed ? Parser::parse('{ __typename }') : '{ __typename }';
        $result = $this->process($this->createMock(QueryComplexityLimiter::class), $developerMode, $source);
        $this->assertNull($result);
    }

    public static function getSources(): array
    {
        return [
            'string in developer mode' => [true, false],
            'document in developer mode' => [true, true],
            'string in production mode' => [false, false],
            'document in production mode' => [false, true],
        ];
    }

    private function process(QueryComplexityLimiter $queryComplexityLimiter, bool $developerMode, mixed $source): mixed
    {
        $exceptionFormatter = $this->createMock(ExceptionFormatter::class);
        $exceptionFormatter->method('shouldShowDetail')->willReturn($developerMode);

        $plugin = new QueryProcessorPlugin($queryComplexityLimiter, $exceptionFormatter);
        return $plugin->beforeProcess(
            $this->createMock(QueryProcessor::class),
            $this->createMock(Schema::class),
            $source
        );
    }
}
