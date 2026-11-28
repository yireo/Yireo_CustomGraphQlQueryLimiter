<?php declare(strict_types=1);

namespace Yireo\CustomGraphQlQueryLimiter\Test\Integration\Model\Config\Backend;

use Magento\Config\Model\Config;
use Magento\Config\Model\ResourceModel\Config\Data\Collection;
use Magento\Framework\Exception\ValidatorException;
use PHPUnit\Framework\Attributes\DataProvider;
use Yireo\IntegrationTestHelper\Test\Integration\AbstractTestCase;

/**
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class PositiveIntegerTest extends AbstractTestCase
{
    private const PATH = 'graphql_query_limiter/settings/query_depth';

    public function testIfValueIsTrimmedWhenSaved()
    {
        $this->saveQueryDepth(' 25 ');
        $this->assertSame('25', $this->getSavedValue());
    }

    public function testIfEmptyValueIsSaved()
    {
        $this->saveQueryDepth('');
        $this->assertSame('', (string)$this->getSavedValue());
    }

    #[DataProvider('getInvalidValues')]
    public function testIfInvalidValueIsNotSaved(string $value)
    {
        try {
            $this->saveQueryDepth($value);
            $this->fail('Expected a ValidatorException for "' . $value . '"');
        } catch (ValidatorException $exception) {
            $this->assertStringContainsString('must be a whole number', $exception->getMessage());
        }

        $this->assertNull($this->getSavedValue());
    }

    public static function getInvalidValues(): array
    {
        return [
            'negative' => ['-1'],
            'text' => ['abc'],
        ];
    }

    private function saveQueryDepth(string $value): void
    {
        $config = $this->objectManager->create(Config::class);
        $config->setSection('graphql_query_limiter');
        $config->setGroups(['settings' => ['fields' => ['query_depth' => ['value' => $value]]]]);
        $config->save();
    }

    private function getSavedValue(): ?string
    {
        $collection = $this->objectManager->create(Collection::class);
        $collection->addFieldToFilter('path', self::PATH);
        $collection->addFieldToFilter('scope', 'default');
        $item = $collection->getFirstItem();
        return $item->getId() ? (string)$item->getValue() : null;
    }
}
