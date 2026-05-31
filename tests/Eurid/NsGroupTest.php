<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for nsgroup XML structure (commands completely missing from EuEpp).
 *
 * Audit ticket #8 P3 — nsGroup* operations missing.
 */
class NsGroupTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    public function testNsGroupCreateCommandStructure(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/nsgroup-create-cmd.xml');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $xpath->registerNamespace('nsgroup', 'http://www.eurid.eu/xml/epp/nsgroup-1.1');

        $name = $xpath->evaluate('string(//nsgroup:create/nsgroup:name)');
        $this->assertNotEmpty($name, 'nsgroup:name must be present in create command');

        $nsList = $xpath->query('//nsgroup:create/nsgroup:ns');
        $this->assertGreaterThan(0, $nsList->length, 'at least one nsgroup:ns is required');
    }

    public function testNsGroupNamespace(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/nsgroup-create-cmd.xml');
        $this->assertStringContainsString(
            'http://www.eurid.eu/xml/epp/nsgroup-1.1',
            $xml,
            'nsgroup namespace must be nsgroup-1.1'
        );
    }
}
