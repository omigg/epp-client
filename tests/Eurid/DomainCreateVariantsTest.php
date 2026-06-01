<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for all 6 domain-create variants from official EURid examples.
 *
 *   01 — minimal create (domain:create only)
 *   02 — with onsite contact (domain-ext:create)
 *   03 — with onsite + nsgroup
 *   04 — with secDNS (standard DNSSEC)
 *   05 — minimal create (different domain)
 *   06 — minimal create (another domain)
 */
class DomainCreateVariantsTest extends TestCase
{
    private string $examplesDir;

    protected function setUp(): void
    {
        $examplesDir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-create');
        if ($examplesDir === false) {
            self::markTestSkipped('docs-eurid/EPP_examples is not available.');
        }
        $this->examplesDir = $examplesDir;
    }

    /** @return array<string, array{string}> */
    public static function createCommandProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-create');
        $data = [];
        for ($i = 1; $i <= 6; $i++) {
            $data["create{$i}-cmd"] = [$dir . "/domain-create{$i}-cmd.xml", sprintf('%02d', $i)];
        }
        // Fix: data provider must return same arity
        return [
            'create01-cmd' => [$dir . '/domain-create01-cmd.xml'],
            'create02-cmd' => [$dir . '/domain-create02-cmd.xml'],
            'create03-cmd' => [$dir . '/domain-create03-cmd.xml'],
            'create04-cmd' => [$dir . '/domain-create04-cmd.xml'],
            'create05-cmd' => [$dir . '/domain-create05-cmd.xml'],
            'create06-cmd' => [$dir . '/domain-create06-cmd.xml'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function createResponseProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-create');
        return [
            'create01-resp' => [$dir . '/domain-create01-resp.xml'],
            'create02-resp' => [$dir . '/domain-create02-resp.xml'],
            'create03-resp' => [$dir . '/domain-create03-resp.xml'],
            'create04-resp' => [$dir . '/domain-create04-resp.xml'],
            'create05-resp' => [$dir . '/domain-create05-resp.xml'],
            'create06-resp' => [$dir . '/domain-create06-resp.xml'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('createCommandProvider')]
    public function testCreateCommandHasRequiredElements(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $name = $xpath->evaluate('string(//domain:create/domain:name)');
        $this->assertNotEmpty($name, "domain:name must be present: $path");
        // authInfo is required but domain:pw may be empty (EURid allows empty auth token)
        $authInfo = $xpath->query('//domain:create/domain:authInfo');
        $this->assertGreaterThan(0, $authInfo->length,
            "domain:authInfo must be present: $path");
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('createResponseProvider')]
    public function testCreateResponseHasCode1000or1001(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $code = (int)$xpath->evaluate('string(//epp:result/@code)');
        $this->assertContains($code, [1000, 1001],
            "Create response must return 1000 or 1001: $path");
    }

    public function testCreate02HasOnsiteExtension(): void
    {
        $path = $this->examplesDir . '/domain-create02-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');
        $onsite = $xpath->evaluate('string(//de:create/de:contact[@type="onsite"])');
        $this->assertNotEmpty($onsite, 'create02 must have onsite contact in extension');
    }

    public function testCreate03HasOnsiteAndNsgroup(): void
    {
        $path = $this->examplesDir . '/domain-create03-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');
        $onsite = $xpath->evaluate('string(//de:create/de:contact[@type="onsite"])');
        $this->assertNotEmpty($onsite, 'create03 must have onsite contact');
        $nsgroups = $xpath->query('//de:create/de:nsgroup');
        $this->assertGreaterThan(0, $nsgroups->length, 'create03 must have nsgroup(s)');
    }

    public function testCreate04HasSecDns(): void
    {
        $path = $this->examplesDir . '/domain-create04-cmd.xml';
        $xml = file_get_contents($path);
        $this->assertStringContainsString('secDNS-1.1', $xml, 'create04 must have secDNS extension');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('secDNS', 'urn:ietf:params:xml:ns:secDNS-1.1');
        $keyData = $xpath->query('//secDNS:create/secDNS:keyData');
        $this->assertGreaterThan(0, $keyData->length, 'create04 must have secDNS:keyData');
    }

    public function testEuEppDomainCreateSupportsOnsiteAndNsgroup(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $pos = strpos($source, 'function domainCreate(');
        $this->assertNotFalse($pos);
        $methodSrc = substr($source, $pos, 3000);
        $this->assertStringContainsString('domain-ext-2.6', $methodSrc);
        $this->assertStringContainsString('onsite', $methodSrc);
        $this->assertStringContainsString('nsgroup', $methodSrc);
    }

    public function testEuEppHasDomainCreateDnssec(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $this->assertStringContainsString(
            'function domainCreateDNSSEC(',
            $source,
            'EuEpp must have domainCreateDNSSEC() for DNSSEC domains'
        );
    }
}
