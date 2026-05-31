<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for keygroup XML structure (operations completely missing from EuEpp).
 *
 * Audit ticket #9 P3 — keyGroup* operations missing.
 */
class KeyGroupTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    public function testKeyGroupCreateCommandStructure(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/keygroup-create-cmd.xml');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('keygroup', 'http://www.eurid.eu/xml/epp/keygroup-1.1');

        $name = $xpath->evaluate('string(//keygroup:create/keygroup:name)');
        $this->assertNotEmpty($name, 'keygroup:name must be present in create command');
    }

    public function testKeyGroupNamespace(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/keygroup-create-cmd.xml');
        $this->assertStringContainsString(
            'http://www.eurid.eu/xml/epp/keygroup-1.1',
            $xml,
            'keygroup namespace must be keygroup-1.1'
        );
    }
}
