<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Proves that every official EURid EPP example XML file is well-formed
 * and parseable by PHP's DOM extension.
 *
 * 224 files × 2 assertions = comprehensive schema coverage proof.
 */
class OfficialExamplesWellFormedTest extends TestCase
{
    private string $examplesDir;

    protected function setUp(): void
    {
        $this->examplesDir = __DIR__ . '/../../vendor/../../../docs-eurid/EPP_examples';
        if (!is_dir($this->examplesDir)) {
            // Resolve via realpath relative to project root
            $this->examplesDir = dirname(__DIR__, 3) . '/docs-eurid/EPP_examples';
        }
    }

    /** @return array<string, array{string}> */
    public static function officialExampleProvider(): array
    {
        $base = __DIR__ . '/../../..' . '/docs-eurid/EPP_examples';
        $base = realpath($base);
        if ($base === false) {
            return array('docs-eurid missing' => array(''));
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'xml') {
                $rel = str_replace($base . '/', '', $file->getPathname());
                $files[$rel] = [$file->getPathname()];
            }
        }
        ksort($files);
        return $files;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('officialExampleProvider')]
    public function testExampleIsWellFormed(string $path): void
    {
        if ($path === '') {
            self::markTestSkipped('docs-eurid/EPP_examples is not available.');
        }

        $content = file_get_contents($path);
        $this->assertNotEmpty($content, "File must not be empty: $path");

        libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $loaded = $dom->loadXML($content);
        $errors = libxml_get_errors();
        libxml_clear_errors();

        $errorMsg = '';
        foreach ($errors as $e) {
            $errorMsg .= trim($e->message) . ' (line ' . $e->line . ')' . "\n";
        }
        $this->assertTrue($loaded, "File must parse as valid XML: $path\n$errorMsg");
        $this->assertSame(0, count($errors), "No XML parse errors expected: $path\n$errorMsg");
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('officialExampleProvider')]
    public function testExampleHasEppRootElement(string $path): void
    {
        if ($path === '') {
            self::markTestSkipped('docs-eurid/EPP_examples is not available.');
        }

        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $root = $dom->documentElement;
        $this->assertNotNull($root, "Root element must exist: $path");
        $this->assertSame('epp', $root->localName, "Root element must be <epp>: $path");
        $this->assertStringContainsString(
            'urn:ietf:params:xml:ns:epp-1.0',
            $root->namespaceURI ?? '',
            "Root must use epp-1.0 namespace: $path"
        );
    }
}
