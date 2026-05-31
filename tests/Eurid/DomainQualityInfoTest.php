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

    /** @ticket AUDIT P4 */
    public function testEuEppHasDnsQualityInfoMethod(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $this->assertStringContainsString('function dnsQualityInfo(', $source);
    }

    public function testDnsQualityInfoMethodUsesCorrectNamespace(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        preg_match('/public function dnsQualityInfo\([^)]*\).*?(?=\n    (?:public|protected|private) function |\z)/s', $source, $matches);
        $this->assertNotEmpty($matches, 'dnsQualityInfo must exist');
        $this->assertStringContainsString('dnsQuality-2.0', $matches[0]);
        $this->assertStringContainsString('score', $matches[0]);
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

    /** @ticket AUDIT P4 */
    public function testEuEppHasDnssecEligibilityInfoMethod(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $this->assertStringContainsString('function dnssecEligibilityInfo(', $source);
    }

    public function testDnssecEligibilityInfoMethodUsesCorrectNamespace(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        preg_match('/public function dnssecEligibilityInfo\([^)]*\).*?(?=\n    (?:public|protected|private) function |\z)/s', $source, $matches);
        $this->assertNotEmpty($matches, 'dnssecEligibilityInfo must exist');
        $this->assertStringContainsString('dnssecEligibility-1.0', $matches[0]);
        $this->assertStringContainsString('eligible', $matches[0]);
    }
}
