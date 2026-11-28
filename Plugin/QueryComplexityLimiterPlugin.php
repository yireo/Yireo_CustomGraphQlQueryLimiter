<?php declare(strict_types=1);

namespace Yireo\CustomGraphQlQueryLimiter\Plugin;

use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\Visitor;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\QueryComplexity;
use GraphQL\Validator\Rules\QueryDepth;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\QueryComplexityLimiter;
use Magento\Framework\GraphQl\Query\QueryParser;
use Yireo\CustomGraphQlQueryLimiter\Config\Config;

class QueryComplexityLimiterPlugin
{
    public function __construct(
        private readonly Config $config,
        private readonly QueryParser $queryParser
    ) {
    }

    public function afterExecute(QueryComplexityLimiter $queryComplexityLimiter, mixed $result): mixed
    {
        $queryDepth = $this->config->getQueryDepth();
        if ($queryDepth !== null) {
            DocumentValidator::addRule(new QueryDepth($queryDepth));
        }

        $queryComplexity = $this->config->getQueryComplexity();
        if ($queryComplexity !== null) {
            DocumentValidator::addRule(new QueryComplexity($queryComplexity));
        }

        return $result;
    }

    /**
     * @return void
     * @throws GraphQlInputException
     */
    public function aroundValidateFieldCount(
        QueryComplexityLimiter $queryComplexityLimiter,
        callable $proceed,
        DocumentNode|string $query
    ) {
        $queryComplexity = $this->config->getQueryComplexity();
        if ($queryComplexity === null) {
            $proceed($query);
            return;
        }

        if (empty($query)) {
            return;
        }

        if (is_string($query)) {
            $query = $this->queryParser->parse($query);
        }

        $totalFieldCount = 0;
        Visitor::visit($query, [
            'leave' => [
                NodeKind::FIELD => function () use (&$totalFieldCount) {
                    $totalFieldCount++;
                },
            ],
        ]);

        if ($totalFieldCount > $queryComplexity) {
            throw new GraphQlInputException(__(
                'Max query complexity should be %1 but got %2.',
                $queryComplexity,
                $totalFieldCount
            ));
        }
    }
}
