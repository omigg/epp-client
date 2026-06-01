<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for all contact operation variants from official EURid examples.
 *
 * contact-create: 7 variants (01-07) — individual, org, various required/optional fields
 * contact-delete: 1 variant (01)
 * contact-info:   4 variants (01-04) — with/without contact-ext fields
 * contact-update: 3 variants (01-03)
 */
class ContactVariantsTest extends TestCase
{
    private string $baseDir;

    protected function setUp(): void
    {
        $baseDir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/contacts');
        if ($baseDir === false) {
            self::markTestSkipped('docs-eurid/EPP_examples is not available.');
        }
        $this->baseDir = $baseDir;
    }

    /** @return array<string, array{string}> */
    public static function createCommandProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/contacts/contact-create');
        return [
            'create01' => [$dir . '/contact-create01-cmd.xml'],
            'create02' => [$dir . '/contact-create02-cmd.xml'],
            'create03' => [$dir . '/contact-create03-cmd.xml'],
            'create04' => [$dir . '/contact-create04-cmd.xml'],
            'create05' => [$dir . '/contact-create05-cmd.xml'],
            'create06' => [$dir . '/contact-create06-cmd.xml'],
            'create07' => [$dir . '/contact-create07-cmd.xml'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function createResponseProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/contacts/contact-create');
        return [
            'create01-resp' => [$dir . '/contact-create01-resp.xml'],
            'create02-resp' => [$dir . '/contact-create02-resp.xml'],
            'create03-resp' => [$dir . '/contact-create03-resp.xml'],
            'create04-resp' => [$dir . '/contact-create04-resp.xml'],
            'create05-resp' => [$dir . '/contact-create05-resp.xml'],
            'create06-resp' => [$dir . '/contact-create06-resp.xml'],
            'create07-resp' => [$dir . '/contact-create07-resp.xml'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function infoResponseProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/contacts/contact-info');
        return [
            'info01-resp' => [$dir . '/contact-info01-resp.xml'],
            'info02-resp' => [$dir . '/contact-info02-resp.xml'],
            'info03-resp' => [$dir . '/contact-info03-resp.xml'],
            'info04-resp' => [$dir . '/contact-info04-resp.xml'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function updateCommandProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/contacts/contact-update');
        return [
            'update01-cmd' => [$dir . '/contact-update01-cmd.xml'],
            'update02-cmd' => [$dir . '/contact-update02-cmd.xml'],
            'update03-cmd' => [$dir . '/contact-update03-cmd.xml'],
        ];
    }

    // -------------------------------------------------------------------------
    // create command variants
    // -------------------------------------------------------------------------

    #[\PHPUnit\Framework\Attributes\DataProvider('createCommandProvider')]
    public function testCreateCommandHasContactId(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('contact', 'urn:ietf:params:xml:ns:contact-1.0');
        $id = $xpath->evaluate('string(//contact:create/contact:id)');
        $this->assertNotEmpty($id, "contact:id must be present: $path");
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('createCommandProvider')]
    public function testCreateCommandHasPostalInfo(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('contact', 'urn:ietf:params:xml:ns:contact-1.0');
        $name = $xpath->evaluate('string(//contact:create/contact:postalInfo/contact:name)');
        $this->assertNotEmpty($name, "contact:postalInfo/name must be present: $path");
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('createResponseProvider')]
    public function testCreateResponseHasCode1000(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $code = (int)$xpath->evaluate('string(//epp:result/@code)');
        $this->assertSame(1000, $code, "Create response must return 1000: $path");
    }

    // -------------------------------------------------------------------------
    // info response variants
    // -------------------------------------------------------------------------

    #[\PHPUnit\Framework\Attributes\DataProvider('infoResponseProvider')]
    public function testInfoResponseHasCode1000(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $code = (int)$xpath->evaluate('string(//epp:result/@code)');
        $this->assertSame(1000, $code, "Info response must return 1000: $path");
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('infoResponseProvider')]
    public function testInfoResponseHasContactExt(string $path): void
    {
        $xml = file_get_contents($path);
        // All EURid contact-info responses include contact-ext extension
        $this->assertStringContainsString(
            'contact-ext',
            $xml,
            "contact-info response must include contact-ext extension: $path"
        );
    }

    public function testInfo02HasContactExtType(): void
    {
        $path = $this->baseDir . '/contact-info/contact-info02-resp.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        // Find contact-ext namespace (could be 1.3 or 1.4)
        $xml = file_get_contents($path);
        $this->assertMatchesRegularExpression('/contact-ext-1\.[34]/', $xml,
            'contact-info02 must use contact-ext-1.3 or 1.4');
    }

    // -------------------------------------------------------------------------
    // update command variants
    // -------------------------------------------------------------------------

    #[\PHPUnit\Framework\Attributes\DataProvider('updateCommandProvider')]
    public function testUpdateCommandHasContactId(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('contact', 'urn:ietf:params:xml:ns:contact-1.0');
        $id = $xpath->evaluate('string(//contact:update/contact:id)');
        $this->assertNotEmpty($id, "contact:id must be present in update: $path");
    }

    // -------------------------------------------------------------------------
    // delete
    // -------------------------------------------------------------------------

    public function testDeleteCommandHasContactId(): void
    {
        $path = $this->baseDir . '/contact-delete/contact-delete01-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('contact', 'urn:ietf:params:xml:ns:contact-1.0');
        $id = $xpath->evaluate('string(//contact:delete/contact:id)');
        $this->assertNotEmpty($id, 'contact:id must be present in delete command');
    }

    public function testDeleteResponseHasCode1000(): void
    {
        $path = $this->baseDir . '/contact-delete/contact-delete01-resp.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $code = (int)$xpath->evaluate('string(//epp:result/@code)');
        $this->assertSame(1000, $code, 'Delete response must return 1000');
    }

    // -------------------------------------------------------------------------
    // Implementation checks
    // -------------------------------------------------------------------------

    public function testEuEppHasContactCreateMethod(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $this->assertStringContainsString('function contactCreate(', $source);
        // Must support contact-ext-1.4 extension (EURid specific)
        $this->assertStringContainsString('contact-ext-1.4', $source);
    }

    public function testEuEppHasContactInfoOverride(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $this->assertStringContainsString('function contactInfo(', $source);
    }

    public function testEuEppHasContactUpdateMethod(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $this->assertStringContainsString('function contactUpdate(', $source);
    }
}
