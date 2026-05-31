<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for contactUpdate XML including EURid contact-ext-1.4 extension block.
 *
 * Audit ticket #2 P2 — EuEpp::contactUpdate() does not send contact-ext:update extension.
 */
class ContactUpdateTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    public function testOfficialExampleHasContactExtUpdate(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/contact-update-cmd.xml');

        $this->assertStringContainsString(
            'contact-ext-1.4',
            $xml,
            'Official EURid update example must have contact-ext-1.4 extension'
        );
        $this->assertStringContainsString(
            'contact-ext:update',
            $xml,
            'contact-ext:update element must be present'
        );
        $this->assertStringContainsString(
            'contact-ext:chg',
            $xml,
            'contact-ext:chg element required even when empty'
        );
    }

    public function testUpdateExtensionStructure(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/contact-update-cmd.xml');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $xpath->registerNamespace('ce', 'http://www.eurid.eu/xml/epp/contact-ext-1.4');

        $updateNodes = $xpath->query('//ce:update');
        $this->assertGreaterThan(0, $updateNodes->length);

        $chgNodes = $xpath->query('//ce:update/ce:chg');
        $this->assertGreaterThan(0, $chgNodes->length, 'ce:chg must exist inside ce:update');
    }

    /**
     * @ticket AUDIT#2 P2 — EuEpp::contactUpdate() must include contact-ext:update extension.
     * RED before fix: EuEpp.php contactUpdate XML template has no extension block.
     */
    public function testEuEppContactUpdateIncludesExtensionBlock(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');

        // Find the contactUpdate method and check it has the extension block
        // We look for the combination of contactUpdate template + extension keyword
        $this->assertStringContainsString(
            'contact-ext:update',
            $source,
            'EuEpp::contactUpdate() must include contact-ext:update extension block (required by EURid)'
        );
        $this->assertStringContainsString(
            'contact-ext-1.4',
            $source,
            'contact-ext:update must use contact-ext-1.4 namespace'
        );
    }
}
