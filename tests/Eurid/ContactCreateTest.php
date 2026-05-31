<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for EuEpp contactCreate() XML builder.
 *
 * Audit ticket #1: contactCreate() sends contact-ext-1.3 instead of 1.4 (P1).
 */
class ContactCreateTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    public function testOfficialExampleUsesContactExt14(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/contact-create-cmd.xml');
        $this->assertStringContainsString(
            'contact-ext-1.4',
            $xml,
            'Official EURid example must use contact-ext-1.4 namespace'
        );
        $this->assertStringNotContainsString('contact-ext-1.3', $xml);
    }

    /**
     * @ticket AUDIT#1 P1 — contactCreate must use contact-ext-1.4 namespace (EuEpp.php:278).
     * RED before fix: EuEpp.php contains contact-ext-1.3 in the XML template.
     */
    public function testEuEppContactCreateDoesNotUseOldNamespace(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');

        $this->assertStringNotContainsString(
            'contact-ext-1.3',
            $source,
            'EuEpp.php must not reference contact-ext-1.3 — server only accepts 1.4'
        );
    }

    public function testContactCreateXmlStructure(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/contact-create-cmd.xml');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $xpath->registerNamespace('contact', 'urn:ietf:params:xml:ns:contact-1.0');
        $xpath->registerNamespace('ce', 'http://www.eurid.eu/xml/epp/contact-ext-1.4');

        $type = $xpath->evaluate('string(//ce:create/ce:type)');
        $this->assertEquals('tech', $type);

        $lang = $xpath->evaluate('string(//ce:create/ce:lang)');
        $this->assertEquals('en', $lang);

        $natural = $xpath->evaluate('string(//ce:create/ce:naturalPerson)');
        $this->assertEquals('false', $natural);
    }
}
