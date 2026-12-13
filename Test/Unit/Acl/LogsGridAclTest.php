<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Test\Unit\Acl;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;

/**
 * mui/index/render only enforces ACL on a listing when its data provider config declares aclResource.
 */
class LogsGridAclTest extends TestCase
{
    private const EXPECTED_RESOURCE = 'GlsPoland_Shipping::gls_logs';

    /**
     * @return void
     */
    public function testLogsGridDataProviderDeclaresAclResource(): void
    {
        $moduleDir = dirname(__DIR__, 3);
        $grid = new DOMDocument();
        $grid->load($moduleDir . '/view/adminhtml/ui_component/gls_shipping_logs_grid.xml');

        $nodes = (new DOMXPath($grid))->query(
            '//dataSource/argument[@name="dataProvider"]/argument[@name="data"]'
            . '/item[@name="config"]/item[@name="aclResource"]'
        );

        $this->assertSame(1, $nodes->length, 'aclResource is missing from the logs grid data provider config.');
        $resource = trim($nodes->item(0)->textContent);
        $this->assertSame(self::EXPECTED_RESOURCE, $resource);

        $acl = new DOMDocument();
        $acl->load($moduleDir . '/etc/acl.xml');
        $declared = (new DOMXPath($acl))->query(sprintf('//resource[@id="%s"]', $resource));
        $this->assertSame(1, $declared->length, sprintf('"%s" is not declared in etc/acl.xml.', $resource));
    }
}
