<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for domain-ext-2.6:update extension in domainUpdateNS() and domainUpdateContact().
 *
 * AUDIT P3:
 * - domainUpdateNS: missing nsgroup add/rem via domain-ext:update
 * - domainUpdateContact: missing onsite/reseller contacts via domain-ext:update
 */
class DomainUpdateExtTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    // --- Fixtures verify official examples ---

    public function testNsgroupUpdateFixtureHasDomainExtUpdate(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-update-nsgroup-cmd.xml');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain-ext', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');
        $nsgroup = $xpath->evaluate('string(//domain-ext:add/domain-ext:nsgroup)');
        $this->assertNotEmpty($nsgroup, 'domain-ext:nsgroup must be present in add block');
    }

    public function testOnsiteUpdateFixtureHasDomainExtUpdate(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-update-onsite-cmd.xml');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain-ext', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');
        $onsiteAdd = $xpath->evaluate('string(//domain-ext:add/domain-ext:contact[@type="onsite"])');
        $onsiteRem = $xpath->evaluate('string(//domain-ext:rem/domain-ext:contact[@type="onsite"])');
        $this->assertNotEmpty($onsiteAdd, 'domain-ext:add onsite contact required');
        $this->assertNotEmpty($onsiteRem, 'domain-ext:rem onsite contact required');
    }

    // --- Source code checks for domainUpdateNS ---

    /** @ticket AUDIT P3 — domainUpdateNS must send domain-ext:update when nsgroups param is set */
    public function testDomainUpdateNsSupportsNsgroup(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        preg_match('/public function domainUpdateNS\([^)]*\).*?(?=\n    (?:public|protected|private) function |\z)/s', $source, $matches);
        $this->assertNotEmpty($matches, 'domainUpdateNS must exist');
        $this->assertStringContainsString('domain-ext:nsgroup', $matches[0], 'domainUpdateNS must support nsgroup in domain-ext:update');
    }

    // --- Source code checks for domainUpdateContact ---

    /** @ticket AUDIT P3 — domainUpdateContact must send domain-ext:update for onsite/reseller contacts */
    public function testDomainUpdateContactSupportsOnsite(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        preg_match('/public function domainUpdateContact\([^)]*\).*?(?=\n    (?:public|protected|private) function |\z)/s', $source, $matches);
        $this->assertNotEmpty($matches, 'domainUpdateContact must exist');
        $this->assertStringContainsString('domain-ext:contact', $matches[0], 'domainUpdateContact must support onsite contacts via domain-ext:update');
    }
}
