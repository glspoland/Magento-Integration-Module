<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Test\Unit\Acl;

use DOMDocument;
use DOMXPath;
use Magento\Framework\Component\ComponentRegistrar;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/**
 * Guards against admin controllers or menu entries that point to undeclared ACL resources,
 * or that silently fall back to Magento_Backend::admin (= any logged-in admin).
 */
class AclConsistencyTest extends TestCase
{
    private const MODULE_NAME = 'GlsPoland_Shipping';
    private const MODULE_NAMESPACE = 'GlsPoland\\Shipping\\';
    private const DEFAULT_BACKEND_RESOURCE = 'Magento_Backend::admin';

    /**
     * Admin controllers allowed to keep Magento_Backend::admin. Intentionally empty:
     * every admin controller of this module must declare its own resource.
     */
    private const DEFAULT_RESOURCE_ALLOW_LIST = [];

    /** @var array<string, string[]> Declared resource ids, cached per module */
    private static array $declaredResources = [];

    /**
     * Get the module root directory.
     *
     * @return string
     */
    private static function moduleDir(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * Check that an ACL resource id is declared in the acl.xml of its owning module.
     *
     * @param string $resourceId
     * @return bool
     */
    private function isDeclared(string $resourceId): bool
    {
        $moduleName = strstr($resourceId, '::', true);

        if ($moduleName === false) {
            return false;
        }

        if (!isset(self::$declaredResources[$moduleName])) {
            $moduleDir = $moduleName === self::MODULE_NAME
                ? self::moduleDir()
                : (new ComponentRegistrar())->getPath(ComponentRegistrar::MODULE, $moduleName);
            self::$declaredResources[$moduleName] = $moduleDir === null
                ? []
                : $this->parseAclIds($moduleDir . '/etc/acl.xml');
        }

        return in_array($resourceId, self::$declaredResources[$moduleName], true);
    }

    /**
     * Parse all resource ids from an acl.xml file.
     *
     * @param string $file
     * @return string[]
     */
    private function parseAclIds(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }

        $dom = new DOMDocument();
        $dom->load($file);
        $ids = [];

        foreach ((new DOMXPath($dom))->query('//resource[@id]') as $node) {
            $ids[] = $node->getAttribute('id');
        }

        return $ids;
    }

    /**
     * Get every concrete controller class under Controller/Adminhtml.
     *
     * @return array<string, array{0: ReflectionClass}>
     */
    public static function adminControllerProvider(): array
    {
        $baseDir = self::moduleDir() . '/Controller/Adminhtml';
        $controllers = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($baseDir));

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen(self::moduleDir()) + 1, -4);
            $className = self::MODULE_NAMESPACE . str_replace('/', '\\', $relative);
            $reflection = new ReflectionClass($className);

            if (!$reflection->isAbstract()) {
                $controllers[$className] = [$reflection];
            }
        }

        ksort($controllers);

        return $controllers;
    }

    /**
     * @dataProvider adminControllerProvider
     * @param ReflectionClass $controller
     * @return void
     */
    public function testAdminControllerResourceIsDeclared(ReflectionClass $controller): void
    {
        $resource = (string)$controller->getConstant('ADMIN_RESOURCE');

        if ($resource === self::DEFAULT_BACKEND_RESOURCE) {
            $this->assertContains(
                $controller->getName(),
                self::DEFAULT_RESOURCE_ALLOW_LIST,
                sprintf('%s inherits %s: any admin can call it.', $controller->getName(), $resource)
            );

            return;
        }

        $this->assertTrue(
            $this->isDeclared($resource),
            sprintf('%s::ADMIN_RESOURCE "%s" is not declared in any acl.xml.', $controller->getName(), $resource)
        );
    }

    /**
     * Resource ids hard-coded in isAllowed('...') calls must be declared too.
     *
     * @dataProvider adminControllerProvider
     * @param ReflectionClass $controller
     * @return void
     */
    public function testLiteralIsAllowedResourcesAreDeclared(ReflectionClass $controller): void
    {
        $source = (string)file_get_contents((string)$controller->getFileName());
        preg_match_all('/isAllowed\(\s*[\'"]([^\'"]+)[\'"]\s*\)/', $source, $matches);

        foreach ($matches[1] as $resource) {
            $this->assertTrue(
                $this->isDeclared($resource),
                sprintf('%s checks undeclared ACL resource "%s".', $controller->getName(), $resource)
            );
        }

        $this->addToAssertionCount(1);
    }

    /**
     * @return void
     */
    public function testMenuResourcesAreDeclared(): void
    {
        $dom = new DOMDocument();
        $dom->load(self::moduleDir() . '/etc/adminhtml/menu.xml');
        $nodes = (new DOMXPath($dom))->query('//add[@resource]');

        $this->assertGreaterThan(0, $nodes->length);

        foreach ($nodes as $node) {
            $resource = $node->getAttribute('resource');
            $this->assertTrue($this->isDeclared($resource), sprintf('menu.xml resource "%s" undeclared.', $resource));
        }
    }
}
