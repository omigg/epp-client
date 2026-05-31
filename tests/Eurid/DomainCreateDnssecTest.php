<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for domainCreateDNSSEC() — AUDIT P2:
 * - missing <domain:registrant>
 * - missing <domain:contact> entries
 * - hardcoded max 2 DNSSEC records (should support N records via loop)
 */
class DomainCreateDnssecTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    public function testOfficialExampleHasRegistrant(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-create-dnssec-cmd.xml');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $registrant = $xpath->evaluate('string(//domain:registrant)');
        $this->assertNotEmpty($registrant, 'domain:registrant must be present');
    }

    public function testOfficialExampleHasContacts(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-create-dnssec-cmd.xml');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $contacts = $xpath->query('//domain:contact');
        $this->assertGreaterThan(0, $contacts->length, 'domain:contact entries must be present');
    }

    public function testOfficialExampleUsesKeyData(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-create-dnssec-cmd.xml');
        $this->assertStringContainsString('secDNS:keyData', $xml);
    }

    /** @ticket AUDIT P2 — domainCreateDNSSEC XML template must contain registrant placeholder */
    public function testDomainCreateDnssecTemplateHasRegistrant(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        // Extract just the domainCreateDNSSEC method body
        preg_match('/public function domainCreateDNSSEC\([^)]*\).*?(?=\n    (?:public|protected|private) function |\z)/s', $source, $matches);
        $this->assertNotEmpty($matches, 'domainCreateDNSSEC method must exist');
        $this->assertStringContainsString('domain:registrant', $matches[0], 'domainCreateDNSSEC template must include domain:registrant');
    }

    /** @ticket AUDIT P2 — domainCreateDNSSEC must loop over DNSSEC records, not hardcode 1-or-2 */
    public function testDomainCreateDnssecUsesLoopForRecords(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        preg_match('/public function domainCreateDNSSEC\([^)]*\).*?(?=\n    (?:public|protected|private) function |\z)/s', $source, $matches);
        $this->assertNotEmpty($matches, 'domainCreateDNSSEC method must exist');
        $methodBody = $matches[0];
        // Must NOT use hardcoded if/elseif for record count
        $this->assertStringNotContainsString("dnssec_records' == 1", $methodBody, 'Must not hardcode dnssec_records == 1');
        $this->assertStringNotContainsString("dnssec_records' == 2", $methodBody, 'Must not hardcode dnssec_records == 2');
        // Must use a loop
        $this->assertMatchesRegularExpression('/foreach.*dnssec/i', $methodBody, 'Must iterate dnssec records with foreach');
    }
}
