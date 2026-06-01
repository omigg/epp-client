<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for all 9 domain-update variants from official EURid examples.
 *
 *   01 — add/rem contacts + chg registrant (domain-ext update)
 *   02 — add keygroup + nsgroup (domain-ext add)
 *   03 — add secDNS keyData
 *   04 — remove all secDNS
 *   05 — remove nameserver
 *   06 — remove nameserver (different)
 *   07 — remove secDNS keyData
 *   08 — add nameserver
 *   09 — add nameserver
 */
class DomainUpdateVariantsTest extends TestCase
{
    private string $examplesDir;

    protected function setUp(): void
    {
        $examplesDir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-update');
        if ($examplesDir === false) {
            self::markTestSkipped('docs-eurid/EPP_examples is not available.');
        }
        $this->examplesDir = $examplesDir;
    }

    /** @return array<string, array{string}> */
    public static function updateCommandProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-update');
        $data = [];
        for ($i = 1; $i <= 9; $i++) {
            $data["update{$i}-cmd"] = [$dir . "/domain-update0{$i}-cmd.xml"];
        }
        return $data;
    }

    /** @return array<string, array{string}> */
    public static function updateResponseProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-update');
        $data = [];
        for ($i = 1; $i <= 9; $i++) {
            $data["update{$i}-resp"] = [$dir . "/domain-update0{$i}-resp.xml"];
        }
        return $data;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('updateCommandProvider')]
    public function testUpdateCommandHasDomainName(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $name = $xpath->evaluate('string(//domain:update/domain:name)');
        $this->assertNotEmpty($name, "domain:name must be present in update command: $path");
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('updateResponseProvider')]
    public function testUpdateResponseHasResultCode(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $code = (int)$xpath->evaluate('string(//epp:result/@code)');
        $this->assertContains($code, [1000, 1001],
            "Update response must return 1000 or 1001: $path");
    }

    public function testUpdate01HasContactAndChgExtension(): void
    {
        $path = $this->examplesDir . '/domain-update01-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');

        // update01 has domain-ext:update with add/rem contacts
        $this->assertStringContainsString(
            'domain-ext-2.6',
            file_get_contents($path),
            'update01 must have domain-ext-2.6 extension'
        );
        $deContacts = $xpath->query('//de:update/de:add/de:contact|//de:update/de:rem/de:contact');
        $this->assertGreaterThan(0, $deContacts->length,
            'update01 must have contact changes in domain-ext');
    }

    public function testUpdate02HasKeyGroupAndNsGroup(): void
    {
        $path = $this->examplesDir . '/domain-update02-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');

        $keygroup = $xpath->evaluate('string(//de:update/de:add/de:keygroup)');
        $this->assertNotEmpty($keygroup, 'update02 must add a keygroup');
        $nsgroup = $xpath->evaluate('string(//de:update/de:add/de:nsgroup)');
        $this->assertNotEmpty($nsgroup, 'update02 must add an nsgroup');
    }

    public function testUpdate03AddsSecDns(): void
    {
        $path = $this->examplesDir . '/domain-update03-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('secDNS', 'urn:ietf:params:xml:ns:secDNS-1.1');

        $keyData = $xpath->query('//secDNS:update/secDNS:add/secDNS:keyData');
        $this->assertGreaterThan(0, $keyData->length, 'update03 must add secDNS:keyData');
    }

    public function testUpdate04RemovesAllSecDns(): void
    {
        $path = $this->examplesDir . '/domain-update04-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('secDNS', 'urn:ietf:params:xml:ns:secDNS-1.1');

        $all = $xpath->query('//secDNS:update/secDNS:rem/secDNS:all');
        $this->assertGreaterThan(0, $all->length, 'update04 must use secDNS:rem/secDNS:all');
    }

    public function testUpdate07RemovesSecDnsKeyData(): void
    {
        $path = $this->examplesDir . '/domain-update07-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('secDNS', 'urn:ietf:params:xml:ns:secDNS-1.1');

        $keyData = $xpath->query('//secDNS:update/secDNS:rem/secDNS:keyData');
        $this->assertGreaterThan(0, $keyData->length, 'update07 must rem secDNS:keyData');
    }

    public function testEuEppDomainUpdateNsSupported(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $this->assertStringContainsString(
            'function domainUpdateNS(',
            $source,
            'EuEpp must have domainUpdateNS() for NS changes'
        );
        $this->assertStringContainsString(
            'function domainUpdateContact(',
            $source,
            'EuEpp must have domainUpdateContact() for contact changes'
        );
    }
}
