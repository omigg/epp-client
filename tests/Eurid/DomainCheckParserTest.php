<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Characterization test: parse domain-check response including domain-ext-2.6 and IDN.
 *
 * Audit ticket #14 P4 — domainCheck() does not return availableDate or IDN mapping.
 */
class DomainCheckParserTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    public function testDomainCheckResponseParsesAvailability(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-check-resp.xml');
        $r = new \SimpleXMLElement($xml);

        $chkData = $r->response->resData->children('urn:ietf:params:xml:ns:domain-1.0')->chkData;

        $results = [];
        foreach ($chkData->cd as $cd) {
            $name = (string)$cd->name;
            $avail = (string)$cd->name->attributes()->avail;
            $reason = (string)$cd->reason ?? '';
            $results[$name] = ['avail' => $avail, 'reason' => $reason];
        }

        $this->assertEquals('true', $results['some-domain-info-0000000000.eu']['avail']);
        $this->assertEquals('false', $results['some-domain-info-1349951245.eu']['avail']);
    }

    public function testDomainCheckResponseContainsDomainExt26AvailableDate(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-check-resp.xml');
        $r = new \SimpleXMLElement($xml);

        $ext = $r->response->extension->children('http://www.eurid.eu/xml/epp/domain-ext-2.6')->chkData;

        $found = false;
        foreach ($ext->domain as $domain) {
            if ((string)$domain->name === 'some-domain-info-1349951246.eu') {
                $found = true;
                $this->assertNotEmpty((string)$domain->availableDate);
            }
        }
        $this->assertTrue($found, 'quarantined domain must have availableDate in extension');
    }

    public function testDomainCheckResponseContainsIdnMapping(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-check-resp.xml');
        $r = new \SimpleXMLElement($xml);

        $idnMapping = $r->response->extension->children('http://www.eurid.eu/xml/epp/idn-1.0')->mapping;

        $aces = [];
        foreach ($idnMapping->name as $name) {
            $aces[] = (string)$name->ace;
        }

        $this->assertContains('xn--andaluca-i2a.eu', $aces);
    }
}
