<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Test\Unit\Config;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;

/**
 * Debug logging stores full SOAP envelopes (recipient data, GLS session ids), so it must be opt-in.
 */
class ConfigDefaultsTest extends TestCase
{
    /**
     * @return void
     */
    public function testDebugIsDisabledByDefault(): void
    {
        $config = new DOMDocument();
        $config->load(dirname(__DIR__, 3) . '/etc/config.xml');
        $nodes = (new DOMXPath($config))->query('//default/carriers/glspoland/debug');

        $this->assertSame(1, $nodes->length, 'carriers/glspoland/debug default not found in etc/config.xml.');
        $this->assertSame('0', trim($nodes->item(0)->textContent));
    }
}
