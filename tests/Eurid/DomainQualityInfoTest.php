<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for dnsQualityInfo() and dnssecEligibilityInfo() — AUDIT P4.
 */
class DomainQualityInfoTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    // --- dnsQualityInfo ---

    public function testDnsQualityResponseParsesScore(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-dnsquality-resp.xml');
        $r = new \SimpleXMLElement($xml);
        $inf = $r->response->resData->children('http://www.eurid.eu/xml/epp/dnsQuality-2.0')->infData;
        $this->assertNotEmpty((string)$inf->score);
    }

    public function testDnsQualityResponseParsesName(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-dnsquality-resp.xml');
        $r = new \SimpleXMLElement($xml);
        $inf = $r->response->resData->children('http://www.eurid.eu/xml/epp/dnsQuality-2.0')->infData;
        $this->assertNotEmpty((string)$inf->name);
    }

    public function testLoginAdvertisesDnsQualityObjectUri(): void
    {
        $client = new EuEppTestDouble(array(EuEppTestDouble::successResponse()));

        $result = $client->login(array(
            'prefix' => 'test',
            'clID' => 't000001',
            'pw' => 'Pass123!',
        ));

        $this->assertSame(1000, $result['code']);

        $dom = new \DOMDocument();
        $dom->loadXML($client->requests[0]);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');

        $objUris = array();
        foreach ($xpath->query('//epp:objURI') as $objUri) {
            $objUris[] = $objUri->textContent;
        }

        $this->assertContains('http://www.eurid.eu/xml/epp/dnsQuality-2.0', $objUris);
    }

    public function testDnsQualityInfoMethodUsesCorrectNamespace(): void
    {
        $client = new EuEppTestDouble(array(file_get_contents($this->fixtureDir . '/domain-dnsquality-resp.xml')));

        $result = $client->dnsQualityInfo(array('domainname' => 'somedomain.eu'));

        $this->assertSame(1000, $result['code']);
        $this->assertSame('somedomain.eu', $result['name']);
        $this->assertSame('10000', $result['score']);
        $this->assertStringContainsString('dnsQuality-2.0', $client->requests[0]);
        $this->assertStringContainsString('<dnsQuality:name>somedomain.eu</dnsQuality:name>', $client->requests[0]);
    }

    // --- dnssecEligibilityInfo ---

    public function testDnssecEligibilityResponseParsesEligible(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-dnsseceligibility-resp.xml');
        $r = new \SimpleXMLElement($xml);
        $inf = $r->response->resData->children('http://www.eurid.eu/xml/epp/dnssecEligibility-1.0')->infData;
        $this->assertNotEmpty((string)$inf->eligible);
    }

    public function testDnssecEligibilityResponseParsesMsg(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-dnsseceligibility-resp.xml');
        $r = new \SimpleXMLElement($xml);
        $inf = $r->response->resData->children('http://www.eurid.eu/xml/epp/dnssecEligibility-1.0')->infData;
        $this->assertNotEmpty((string)$inf->msg);
    }

    public function testDnssecEligibilityInfoMethodUsesCorrectNamespace(): void
    {
        $client = new EuEppTestDouble(array(file_get_contents($this->fixtureDir . '/domain-dnsseceligibility-resp.xml')));

        $result = $client->dnssecEligibilityInfo(array('domainname' => 'somedomain.eu'));

        $this->assertSame(1000, $result['code']);
        $this->assertSame('somedomain.eu', $result['name']);
        $this->assertSame('true', $result['eligible']);
        $this->assertStringContainsString('dnssecEligibility-1.0', $client->requests[0]);
        $this->assertStringContainsString('<dnssecEligibility:name>somedomain.eu</dnssecEligibility:name>', $client->requests[0]);
    }
}
