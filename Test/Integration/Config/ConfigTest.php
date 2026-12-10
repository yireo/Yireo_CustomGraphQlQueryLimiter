<?php declare(strict_types=1);

namespace Yireo\CustomGraphQlQueryLimiter\Test\Integration\Config;

use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\Structure\Element\Section;
use Yireo\CustomGraphQlQueryLimiter\Config\Config;
use Yireo\CustomGraphQlQueryLimiter\Model\Config\Backend\PositiveInteger;
use Yireo\IntegrationTestHelper\Test\Integration\AbstractTestCase;

class ConfigTest extends AbstractTestCase
{
    public function testIfDefaultValuesAreUsed()
    {
        $config = $this->objectManager->get(Config::class);
        $this->assertSame(20, $config->getQueryDepth());
        $this->assertSame(300, $config->getQueryComplexity());
    }

    /**
     * @magentoConfigFixture graphql_query_limiter/settings/query_depth 7
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_depth 7
     * @magentoConfigFixture graphql_query_limiter/settings/query_complexity 70
     * @magentoConfigFixture current_store graphql_query_limiter/settings/query_complexity 70
     */
    public function testIfConfiguredValuesAreUsed()
    {
        $config = $this->objectManager->get(Config::class);
        $this->assertSame(7, $config->getQueryDepth());
        $this->assertSame(70, $config->getQueryComplexity());
    }

    /**
     * @magentoAppArea adminhtml
     */
    public function testIfFieldsUsePositiveIntegerBackendModel()
    {
        $structure = $this->objectManager->get(Structure::class);
        foreach (['query_depth', 'query_complexity'] as $fieldId) {
            $field = $structure->getElementByConfigPath('graphql_query_limiter/settings/' . $fieldId);
            $this->assertInstanceOf(Field::class, $field);
            $this->assertTrue($field->hasBackendModel());
            $this->assertInstanceOf(PositiveInteger::class, $field->getBackendModel());
            $this->assertTrue($field->showInDefault());
        }
    }

    /**
     * @magentoAppArea adminhtml
     */
    public function testIfSectionIsProtectedByAclResource()
    {
        $section = $this->objectManager->get(Structure::class)->getElement('graphql_query_limiter');
        $this->assertInstanceOf(Section::class, $section);
        $this->assertSame('Yireo_CustomGraphQlQueryLimiter::config', $section->getAttribute('resource'));
    }
}
