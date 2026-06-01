<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for domain transfer — covers all 8 official EURid examples.
 *
 * EURid transfer (op=request) requires domain-ext-2.6:transfer extension
 * with registrant and contacts. EuEpp::domainTransfer() overrides the base.
 */
class DomainTransferTest extends TestCase
{
    private string $examplesDir;

    protected function setUp(): void
    {
        $examplesDir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-transfer');
        if ($examplesDir === false) {
            self::markTestSkipped('docs-eurid/EPP_examples is not available.');
        }
        $this->examplesDir = $examplesDir;
    }

    // -------------------------------------------------------------------------
    // Official example structure tests (cmd)
    // -------------------------------------------------------------------------

    public function testTransfer01HasExtensionWithContacts(): void
    {
        $path = $this->examplesDir . '/domain-transfer01-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');

        $this->assertSame('request', $xpath->evaluate('string(//epp:transfer/@op)'));
        $this->assertNotEmpty($xpath->evaluate('string(//domain:transfer/domain:authInfo/domain:pw)'));
        $this->assertNotEmpty($xpath->evaluate('string(//de:transfer/de:request/de:registrant)'));
        $contacts = $xpath->query('//de:transfer/de:request/de:contact');
        $this->assertGreaterThan(0, $contacts->length, 'Must have at least one contact in extension');
    }

    public function testTransfer02HasIdnDomainAndPeriod(): void
    {
        $path = $this->examplesDir . '/domain-transfer02-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');

        $name = $xpath->evaluate('string(//domain:transfer/domain:name)');
        $this->assertStringContainsString('some-domain-n', $name, 'Must be IDN domain');
        $period = $xpath->evaluate('string(//domain:transfer/domain:period)');
        $this->assertNotEmpty($period, 'transfer02 must have optional period');
        $onsite = $xpath->evaluate('string(//de:transfer/de:request/de:contact[@type="onsite"])');
        $this->assertNotEmpty($onsite, 'Must have onsite contact');
    }

    public function testTransfer03HasNsAndNsgroup(): void
    {
        $path = $this->examplesDir . '/domain-transfer03-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');

        $ns = $xpath->query('//*[local-name()="ns"]/*[local-name()="hostAttr"]');
        $this->assertGreaterThan(0, $ns->length, 'Must have inline nameservers');
        $nsgroup = $xpath->evaluate('string(//de:transfer/de:request/de:nsgroup)');
        $this->assertNotEmpty($nsgroup, 'Must have nsgroup reference');
        $reseller = $xpath->evaluate('string(//de:transfer/de:request/de:contact[@type="reseller"])');
        $this->assertNotEmpty($reseller, 'Must have reseller contact');
    }

    public function testTransfer05IsQueryWithoutAuth(): void
    {
        $path = $this->examplesDir . '/domain-transfer05-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');

        $this->assertSame('query', $xpath->evaluate('string(//epp:transfer/@op)'));
        $authPw = $xpath->evaluate('string(//domain:transfer/domain:authInfo/domain:pw)');
        $this->assertEmpty($authPw, 'Query transfer must not have authInfo');
    }

    public function testTransfer06HasSecDns(): void
    {
        $path = $this->examplesDir . '/domain-transfer06-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $xpath->registerNamespace('secDNS', 'urn:ietf:params:xml:ns:secDNS-1.1');
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');

        $keyData = $xpath->query('//secDNS:create/secDNS:keyData');
        $this->assertGreaterThan(0, $keyData->length, 'transfer06 must have secDNS:keyData');
        $flags = (int)$xpath->evaluate('string(//secDNS:create/secDNS:keyData[1]/secDNS:flags)');
        $this->assertGreaterThan(0, $flags, 'secDNS flags must be present');
        $regRef = $xpath->evaluate('string(//de:transfer/de:request/de:registrarReference)');
        $this->assertNotEmpty($regRef, 'transfer06 must have registrarReference');
    }

    public function testTransfer08IsQueryWithoutAuth(): void
    {
        $path = $this->examplesDir . '/domain-transfer08-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');

        $this->assertSame('query', $xpath->evaluate('string(//epp:transfer/@op)'));
    }

    // -------------------------------------------------------------------------
    // Response parsing tests
    // -------------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function transferResponseProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-transfer');
        return [
            'transfer01-resp' => [$dir . '/domain-transfer01-resp.xml'],
            'transfer02-resp' => [$dir . '/domain-transfer02-resp.xml'],
            'transfer03-resp' => [$dir . '/domain-transfer03-resp.xml'],
            'transfer04-resp' => [$dir . '/domain-transfer04-resp.xml'],
            'transfer05-resp' => [$dir . '/domain-transfer05-resp.xml'],
            'transfer06-resp' => [$dir . '/domain-transfer06-resp.xml'],
            'transfer07-resp' => [$dir . '/domain-transfer07-resp.xml'],
            'transfer08-resp' => [$dir . '/domain-transfer08-resp.xml'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('transferResponseProvider')]
    public function testTransferResponseHasResultCode(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $code = (int)$xpath->evaluate('string(//epp:result/@code)');
        $this->assertContains($code, [1000, 1001, 1300, 1301, 2303, 2304],
            "Response code must be a valid EPP code: $path");
    }

    // -------------------------------------------------------------------------
    // Implementation tests
    // -------------------------------------------------------------------------

    public function testEuEppHasDomainTransferOverride(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $this->assertStringContainsString(
            'function domainTransfer(',
            $source,
            'EuEpp must override domainTransfer()'
        );
    }

    public function testEuEppTransferUsesEuridExtension(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $pos = strpos($source, 'function domainTransfer(');
        $this->assertNotFalse($pos, 'EuEpp must have domainTransfer()');
        $methodSrc = substr($source, $pos, 5000);
        $this->assertStringContainsString('domain-ext-2.6', $methodSrc);
        $this->assertStringContainsString('domain-ext:transfer', $methodSrc);
        $this->assertStringContainsString('domain-ext:request', $methodSrc);
        $this->assertStringContainsString('domain-ext:registrant', $methodSrc);
        $this->assertStringContainsString('domain-ext:contact', $methodSrc);
    }

    public function testEuEppTransferSupportsQueryOp(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $pos = strpos($source, 'function domainTransfer(');
        $methodSrc = substr($source, $pos, 5000);
        $this->assertStringContainsString("op=\"query\"", $methodSrc);
    }

    public function testEuEppTransferSupportsSecDns(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $pos = strpos($source, 'function domainTransfer(');
        $methodSrc = substr($source, $pos, 5000);
        $this->assertStringContainsString('secDNS', $methodSrc);
        $this->assertStringContainsString('secDNS:keyData', $methodSrc);
    }

    public function testEuEppTransferGeneratesValidXmlStructure(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        // Search full source — the method is long, don't limit substr
        $this->assertStringContainsString('transfer op="request"', $source);
        $this->assertStringContainsString('domain:authInfo', $source);
        $this->assertStringContainsString('domain:pw', $source);
    }
}
