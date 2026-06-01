<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for all 13 domain-info response variants from official EURid examples.
 *
 * Variant summary:
 *   01 — standard with nsgroups + domain-ext-2.6
 *   02 — with authInfo-1.1 extension
 *   03-05 — standard with onHold/quarantined/suspended fields
 *   06-07 — IDN domain (idn-1.0 extension)
 *   09 — with secDNS-1.1
 *   10 — suspended=true
 *   11 — IDN
 */
class DomainInfoVariantsTest extends TestCase
{
    private string $examplesDir;

    protected function setUp(): void
    {
        $examplesDir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-info');
        if ($examplesDir === false) {
            self::markTestSkipped('docs-eurid/EPP_examples is not available.');
        }
        $this->examplesDir = $examplesDir;
    }

    /** @return array<string, array{string}> */
    public static function domainInfoResponseProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-info');
        $data = [];
        for ($i = 1; $i <= 13; $i++) {
            $key = sprintf('domain-info%02d', $i);
            $data[$key] = [$dir . '/domain-info' . sprintf('%02d', $i) . '-resp.xml'];
        }
        return $data;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('domainInfoResponseProvider')]
    public function testInfoResponseHasCode1000(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $code = (int)$xpath->evaluate('string(//epp:result/@code)');
        $this->assertSame(1000, $code, "domain:info response must return code 1000: $path");
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('domainInfoResponseProvider')]
    public function testInfoResponseHasDomainName(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $name = $xpath->evaluate('string(//domain:infData/domain:name)');
        $this->assertNotEmpty($name, "domain:name must be present: $path");
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('domainInfoResponseProvider')]
    public function testInfoResponseHasDomainExtension(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');
        // All domain-info responses must have domain-ext-2.6 infData with onHold
        $onHold = $xpath->evaluate('string(//de:infData/de:onHold)');
        $this->assertNotEmpty($onHold, "domain-ext:onHold must be present: $path");
        $this->assertContains($onHold, ['true', 'false'],
            "domain-ext:onHold must be boolean: $path");
    }

    public function testInfo01HasNsgroupExtension(): void
    {
        $path = $this->examplesDir . '/domain-info01-resp.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');

        $nsgroups = $xpath->query('//de:infData/de:nsgroup');
        $this->assertGreaterThan(0, $nsgroups->length, 'info01 must have nsgroup in domain-ext');
        $onHold = $xpath->evaluate('string(//de:infData/de:onHold)');
        $this->assertSame('false', $onHold);
    }

    public function testInfo02HasAuthInfoExtension(): void
    {
        $path = $this->examplesDir . '/domain-info02-resp.xml';
        $xml = file_get_contents($path);
        $this->assertStringContainsString('authInfo-1.1', $xml,
            'info02 must include authInfo-1.1 extension');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('authInfo', 'http://www.eurid.eu/xml/epp/authInfo-1.1');
        $validUntil = $xpath->evaluate('string(//authInfo:infData/authInfo:validUntil)');
        $this->assertNotEmpty($validUntil, 'authInfo-1.1 must have validUntil date');
    }

    public function testInfo09HasSecDns(): void
    {
        $path = $this->examplesDir . '/domain-info09-resp.xml';
        $xml = file_get_contents($path);
        $this->assertStringContainsString('secDNS-1.1', $xml,
            'info09 must include secDNS extension');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('secDNS', 'urn:ietf:params:xml:ns:secDNS-1.1');
        $flags = $xpath->evaluate('string(//secDNS:infData/secDNS:keyData/secDNS:flags)');
        $this->assertNotEmpty($flags, 'secDNS:flags must be present in info09');
    }

    public function testInfo10HasSuspendedTrue(): void
    {
        $path = $this->examplesDir . '/domain-info10-resp.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');
        $suspended = $xpath->evaluate('string(//de:infData/de:suspended)');
        $this->assertSame('true', $suspended, 'info10 must have suspended=true');
    }

    public function testInfo11HasIdnExtension(): void
    {
        $path = $this->examplesDir . '/domain-info11-resp.xml';
        $xml = file_get_contents($path);
        $this->assertStringContainsString('idn-1.0', $xml,
            'info11 must include IDN extension');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('idn', 'http://www.eurid.eu/xml/epp/idn-1.0');
        // idn:ace is nested inside idn:mapping/idn:name/idn:ace
        $ace = $xpath->evaluate('string(//idn:mapping/idn:name/idn:ace)');
        $this->assertNotEmpty($ace, 'idn:ace must be present in info11');
        $unicode = $xpath->evaluate('string(//idn:mapping/idn:name/idn:unicode)');
        $this->assertNotEmpty($unicode, 'idn:unicode must be present in info11');
    }

    public function testEuEppDomainInfoParsesExtFields(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $pos = strpos($source, 'function domainInfo(');
        $this->assertNotFalse($pos, 'EuEpp must override domainInfo()');
        $methodSrc = substr($source, $pos, 6000);
        $this->assertStringContainsString('domain-ext-2.6', $methodSrc);
        $this->assertStringContainsString('onHold', $methodSrc);
        $this->assertStringContainsString('quarantined', $methodSrc);
        $this->assertStringContainsString('suspended', $methodSrc);
    }
}
