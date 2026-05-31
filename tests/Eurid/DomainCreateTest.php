<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for domainCreate XML including domain-ext-2.6 extension.
 *
 * Audit ticket #5 P2 — domainCreate() missing domain-ext:create extension.
 */
class DomainCreateTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    public function testSimpleDomainCreateHasRequiredFields(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-create-cmd.xml');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');

        $name = $xpath->evaluate('string(//domain:create/domain:name)');
        $this->assertNotEmpty($name);

        $registrant = $xpath->evaluate('string(//domain:create/domain:registrant)');
        $this->assertNotEmpty($registrant, 'registrant is required');

        $billing = $xpath->evaluate('string(//domain:create/domain:contact[@type="billing"])');
        $this->assertNotEmpty($billing, 'billing contact is required');
    }

    /**
     * @ticket AUDIT#5 P2 — EuEpp::domainCreate() must support domain-ext-2.6 extension.
     * RED before fix: EuEpp.php domainCreate XML template has no extension block.
     */
    public function testEuEppDomainCreateSupportsExtension(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');

        $this->assertStringContainsString(
            'domain-ext-2.6',
            substr($source, strpos($source, 'function domainCreate(')),
            'EuEpp::domainCreate() must include domain-ext-2.6 extension support'
        );
        $this->assertStringContainsString(
            'domain-ext:create',
            $source,
            'EuEpp::domainCreate() must emit domain-ext:create element when needed'
        );
    }

    /**
     * @ticket AUDIT#5 P2 — domainCreate with onsite/nsgroup extension.
     */
    public function testDomainCreateExtensionWithOnsiteAndNsgroup(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-create-ext-cmd.xml');

        $this->assertStringContainsString(
            'domain-ext-2.6',
            $xml,
            'Extended domain create must use domain-ext-2.6 namespace'
        );
        $this->assertStringContainsString('domain-ext:contact', $xml);
        $this->assertStringContainsString('domain-ext:nsgroup', $xml);

        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');

        $onsite = $xpath->evaluate('string(//de:create/de:contact[@type="onsite"])');
        $this->assertEquals('c119', $onsite);

        $nsgroups = $xpath->query('//de:create/de:nsgroup');
        $this->assertEquals(2, $nsgroups->length);
    }
}
